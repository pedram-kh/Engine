<?php

declare(strict_types=1);

use App\Modules\Ai\Jobs\WriteAiDrafts;
use App\Modules\Ai\Models\AiDraft;
use App\Modules\Ai\Models\AiRun;
use App\Modules\Ai\Models\AiUsageMonth;
use App\Modules\Ai\Provider\AiAnswer;
use App\Modules\Ai\Provider\AiProviderFailure;
use App\Modules\Ai\Provider\AiRequest;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Brands\Enums\BrandStatus;
use App\Modules\Brands\Models\Brand;
use App\Modules\Strategy\Models\WaveUsp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Tests\Support\Pl91Fixtures as AI;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-9.1: one run from the press of the button to its end. A failed or refused run saves its line and nothing else.
 */

beforeEach(function (): void {
    Queue::fake();
    Sleep::fake();
});

it('asked, running, done: the press answers at once, the job writes the drafts, the page reads them', function (): void {
    $w = AI::world();
    $r = AI::call($w, 'POST', 'usps')->assertStatus(202);
    expect($r->json('data.started'))->toBeTrue()->and($r->json('data.run.state'))->toBe('asked')->and($r->json('data.run.asked_by'))->toBe($w['staff']->name);
    $run = AiRun::query()->withoutGlobalScopes()->sole();
    Queue::assertPushed(WriteAiDrafts::class, static fn (WriteAiDrafts $j): bool => $j->runId === $run->id && $j->connection === 'database_ai' && $j->queue === 'ai');
    expect(AuditLog::query()->where('action', 'ai_run.asked')->sole()->metadata)->toEqual(['wave' => $w['wave']->ulid, 'market' => null, 'ai_kind' => 'usps', 'with_file' => false, 'wave_creator' => null, 'script' => null, 'concept' => null, 'language' => null]);

    $during = null;
    AI::fake()->then(function (AiRequest $q) use (&$during, $run): string {
        $during = $run->fresh()?->state->value;

        return AI::uspAnswer([['title' => 'Soft on hands'], ['title' => 'Made in one village']]);
    });
    $run = AI::work($run);
    expect($during)->toBe('running')->and($run->state->value)->toBe('done')->and($run->attempts)->toBe(1)->and($run->started_at)->not->toBeNull()->and($run->finished_at)->not->toBeNull();

    $page = AI::call($w, 'GET', 'usps')->assertOk();
    expect($page->json('data.run.state'))->toBe('done')->and(array_column(array_column($page->json('data.drafts'), 'content'), 'title'))->toBe(['Soft on hands', 'Made in one village'])
        ->and($page->json('data.changed_since'))->toBeFalse()->and($page->json('data.client_sees'))->toBeFalse();
    AI::call($w, 'GET', 'runs/'.$run->ulid)->assertOk()->assertJsonPath('data.state', 'done');
    expect(WaveUsp::query()->withoutGlobalScopes()->count())->toBe(0);   // nothing is accepted without a person
});

it('two people press: one run, and the second is given that one', function (): void {
    $w = AI::world();
    $first = AI::call($w, 'POST', 'usps')->assertStatus(202)->json('data.run.id');
    AI::call($w, 'POST', 'usps', [], $w['admin'])->assertStatus(202)->assertJsonPath('data.started', false)->assertJsonPath('data.run.id', $first);
    expect(AiRun::query()->withoutGlobalScopes()->count())->toBe(1);
    Queue::assertPushed(WriteAiDrafts::class, 1);
    AI::work(AiRun::query()->withoutGlobalScopes()->sole());
    AI::call($w, 'POST', 'usps')->assertStatus(202)->assertJsonPath('data.started', true);   // control: after the end a new one starts
});

it('a failed or refused run saves nothing but its line', function (Closure $line, string $state, string $code, int $attempts): void {
    $w = AI::world();
    AI::fake()->then(...$line());
    $run = AI::ask($w);
    expect([$run->state->value, $run->failure_code, $run->attempts])->toBe([$state, $code, $attempts])
        ->and(AiDraft::query()->withoutGlobalScopes()->count())->toBe(0)->and(WaveUsp::query()->withoutGlobalScopes()->count())->toBe(0);
    AI::call($w, 'GET', 'usps')->assertOk()->assertJsonPath('data.run.reason', $code)->assertJsonPath('data.drafts', []);
})->with([
    'the key is refused' => [fn () => [new AiProviderFailure(AiProviderFailure::KEY)], 'failed', 'provider_key_refused', 1],
    'down twice' => [fn () => [new AiProviderFailure(AiProviderFailure::DOWN, true, true), new AiProviderFailure(AiProviderFailure::DOWN, true, true)], 'failed', 'provider_down', 2],
    'the model would not' => [fn () => [new AiAnswer(AiAnswer::REFUSED, '', 10, 0)], 'failed', 'model_refused', 1],
    'not json, twice' => [fn () => ['I cannot', 'Sorry'], 'failed', 'bad_answer', 2],
    'cut, twice' => [fn () => [new AiAnswer(AiAnswer::CUT, '{"usps":[', 10, 10), new AiAnswer(AiAnswer::CUT, '{"usps":[', 10, 10)], 'failed', 'bad_answer', 2],
    'cut, but it can be read' => [fn () => [new AiAnswer(AiAnswer::CUT, AI::uspAnswer([['title' => 'Half a set']]), 10, 10), new AiAnswer(AiAnswer::CUT, AI::uspAnswer([['title' => 'Half a set']]), 10, 10)], 'failed', 'bad_answer', 2],
    'our own mistake' => [fn () => [fn () => throw new LogicException('a mistake with a TEXT in it')], 'failed', 'internal_error', 1],
]);

it('one bad answer or a provider that was away for a moment is tried once more', function (Closure $first): void {
    $w = AI::world();
    AI::fake()->then($first(), AI::uspAnswer([['title' => 'Second try']]));
    $run = AI::ask($w);
    expect($run->state->value)->toBe('done')->and($run->attempts)->toBe(2)->and(AI::waiting())->toHaveCount(1);
})->with(['a bad answer' => [fn () => '{"usps":[]}'], 'busy' => [fn () => new AiProviderFailure(AiProviderFailure::BUSY, true)]]);

it('the queue delivers a job twice while the first is still writing: the provider is asked once', function (): void {
    $w = AI::world();
    AI::call($w, 'POST', 'usps')->assertStatus(202);
    $run = AiRun::query()->withoutGlobalScopes()->sole();
    AI::fake()->then(function () use ($run): string {
        AI::work($run);

        return AI::uspAnswer([['title' => 'Once']]);
    });
    $run = AI::work($run);
    expect($run->state->value)->toBe('done')->and($run->attempts)->toBe(1)->and(AI::fake()->requests)->toHaveCount(1)->and(AI::waiting())->toHaveCount(1);
});

it('a second attempt is made when there is money left for exactly one, whatever the first one cost', function (): void {
    $w = AI::world();
    $once = intdiv(AI::ask($w)->set_aside_micros, 2);
    AiUsageMonth::query()->delete();

    // The first answer costs 20 x 2 + 10 x 10 = 140 millionths.
    foreach ([[140, 'done', 2], [139, 'failed', 1]] as [$left, $state, $attempts]) {
        AI::limits(AI::MUCH, AI::MUCH, $once + $left);
        AI::fake()->then(new AiAnswer(AiAnswer::COMPLETE, 'not json', 20, 10), AI::uspAnswer([['title' => 'Second']]));
        $run = AI::ask($w);
        expect([$run->state->value, $run->attempts])->toBe([$state, $attempts], "{$left} millionths left");
    }
});

it('no second attempt when the money that was set aside is not enough for one', function (): void {
    $w = AI::world();
    AI::call($w, 'POST', 'usps');
    $run = AiRun::query()->withoutGlobalScopes()->sole();
    $once = intdiv($run->set_aside_micros, 2);
    AiUsageMonth::query()->delete();
    $run->delete();

    AI::limits(AI::MUCH, AI::MUCH, $once);
    AI::fake()->then('not json', AI::uspAnswer([['title' => 'Never asked']]));
    $run = AI::ask($w);
    expect($run->state->value)->toBe('failed')->and($run->attempts)->toBe(1)->and(AI::fake()->requests)->toHaveCount(1)->and($run->cost_micros)->toBeLessThanOrEqual($once);
});

it('the approved section, the archived brand and a changed setting are checked again when the job starts', function (Closure $change, string $state, string $code): void {
    $w = AI::world();
    AI::call($w, 'POST', 'usps')->assertStatus(202);
    $change($w);
    $run = AI::work(AiRun::query()->withoutGlobalScopes()->sole());
    expect([$run->state->value, $run->failure_code, $run->cost_micros])->toBe([$state, $code, 0])->and(AI::fake()->requests)->toBe([]);
})->with([
    'approved' => [fn (array $w) => AI::approve($w, 'usps'), 'refused', 'section_approved'],
    'archived' => [fn (array $w) => $w['brand']->update(['status' => BrandStatus::Archived]), 'refused', 'brand_archived'],
    'another model' => [fn (array $w) => AiRun::query()->withoutGlobalScopes()->update(['model' => 'another']), 'failed', 'settings_changed'],
]);

it('approved while the model was writing: no draft is saved, and what it cost is counted for the platform', function (): void {
    $w = AI::world();
    AI::fake()->then(function () use ($w): string {
        AI::approve($w, 'usps');

        return AI::uspAnswer([['title' => 'Too late']]);
    });
    $run = AI::ask($w);
    expect($run->state->value)->toBe('refused')->and($run->failure_code)->toBe('section_approved')->and($run->cost_micros)->toBeGreaterThan(0)
        ->and(AiDraft::query()->withoutGlobalScopes()->count())->toBe(0)->and(AiUsageMonth::query()->whereNull('agency_id')->sole()->spent_micros)->toBe($run->cost_micros);
});

it('the sweep closes what a dead worker left, with its cost, and leaves a fresh run alone; a late answer is then not saved', function (): void {
    $w = AI::world();
    AI::call($w, 'POST', 'usps');
    $run = AiRun::query()->withoutGlobalScopes()->sole();
    $aside = $run->set_aside_micros;

    $this->travel(14)->minutes();
    $this->artisan('ai:sweep')->assertSuccessful();
    expect($run->refresh()->state->value)->toBe('asked');

    AI::fake()->then(function (): string {
        $this->travel(16)->minutes();
        $this->artisan('ai:sweep --dry-run')->assertSuccessful();
        expect(AiRun::query()->withoutGlobalScopes()->sole()->state->value)->toBe('running');
        $this->artisan('ai:sweep')->assertSuccessful();

        return AI::uspAnswer([['title' => 'Too late']]);
    });
    $run = AI::work($run);
    expect($run->state->value)->toBe('failed')->and($run->failure_code)->toBe('worker_stopped')->and($run->cost_micros)->toBe($aside)
        ->and(AiDraft::query()->withoutGlobalScopes()->count())->toBe(0);
    $m = AiUsageMonth::query()->whereNull('agency_id')->sole();
    expect([$m->reserved_micros, $m->spent_micros])->toBe([0, $aside]);

    AI::call($w, 'POST', 'usps')->assertStatus(202);
    $this->travel(16)->minutes();
    $this->artisan('ai:sweep')->assertSuccessful();
    $never = AiRun::query()->withoutGlobalScopes()->latest('id')->firstOrFail();
    expect($never->failure_code)->toBe('not_started')->and($never->cost_micros)->toBe(0);
});

it('a job that dies says so in a code: the class of the error in the log, never its words', function (): void {
    $w = AI::world();
    AI::call($w, 'POST', 'usps');
    $run = AiRun::query()->withoutGlobalScopes()->sole();
    $seen = [];
    Log::listen(function ($m) use (&$seen): void {
        $seen[] = $m->message.' '.json_encode($m->context);
    });
    (new WriteAiDrafts($run->id))->failed(new RuntimeException('PRIVATE WORDS'));
    expect($run->refresh()->failure_code)->toBe('worker_stopped');
    expect(implode("\n", $seen))->toContain('RuntimeException');
    AI::lacks(implode("\n", $seen), 'PRIVATE WORDS');
});

it('ruling Q8: no text that was sent or written stands in the run, the audit log, the job or the server log', function (): void {
    $w = AI::world();
    AI::answers($w, ['pain_point' => ['text' => 'MARKER-PAIN']]);
    $seen = [];
    Log::listen(function ($m) use (&$seen): void {
        $seen[] = $m->message.' '.json_encode($m->context);
    });
    AI::fake()->then('MARKER-ANSWER', AI::uspAnswer([['title' => 'MARKER-TITLE']]));
    $run = AI::ask($w);
    expect(AI::fake()->requests[0]->data)->toContain('MARKER-PAIN');   // control: it was sent
    AI::fake()->then(fn () => throw new LogicException('MARKER-ANSWER in an error'));
    AI::ask($w);   // a run that ends in an error writes to the server log
    $kept = json_encode(AiRun::query()->withoutGlobalScopes()->get()->makeVisible([])->toArray()).json_encode(AuditLog::query()->get()->toArray()).implode("\n", $seen).serialize(new WriteAiDrafts($run->id));
    expect($seen)->not->toBe([]);
    AI::lacks($kept, 'MARKER-PAIN', 'MARKER-ANSWER', 'MARKER-TITLE', 'Example Soap');
    expect($run->sent_fields)->toEqual(['brand.name' => 12, 'brand.description' => 37, 'brand.industry' => 6, 'questionnaire.pain_point' => 11]);
});

it('the clean-up deletes draft texts after 90 days and run lines after 24 months, not a day before', function (): void {
    $w = AI::world();
    AI::fake()->then(AI::uspAnswer([['title' => 'One'], ['title' => 'Two']]));
    AI::ask($w);
    AI::call($w, 'POST', 'drafts/throw-away', ['drafts' => [AI::waiting()[0]]])->assertOk();

    $this->travel(89)->days();
    $this->artisan('ai:prune')->assertSuccessful();
    expect(AiDraft::query()->withoutGlobalScopes()->whereNotNull('content')->count())->toBe(2);
    $this->travel(2)->days();
    $this->artisan('ai:prune --dry-run')->assertSuccessful();
    expect(AiDraft::query()->withoutGlobalScopes()->whereNotNull('content')->count())->toBe(2);
    $this->artisan('ai:prune')->assertSuccessful();
    expect(AiDraft::query()->withoutGlobalScopes()->whereNotNull('content')->count())->toBe(0)->and(AiDraft::query()->withoutGlobalScopes()->whereNotNull('checks')->count())->toBe(0)
        ->and(AiDraft::query()->withoutGlobalScopes()->orderBy('position')->pluck('state')->map->value->all())->toBe(['thrown_away', 'expired']);
    $this->travel(22)->months();
    $this->artisan('ai:prune')->assertSuccessful();
    expect(AiRun::query()->withoutGlobalScopes()->count())->toBeLessThanOrEqual(1);
    $this->travel(3)->months();
    $this->artisan('ai:prune')->assertSuccessful();
    expect(AiRun::query()->withoutGlobalScopes()->count())->toBe(0)->and(AiDraft::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('a PDF: one of this brand\'s, picked by a person, counted by the provider before it is sent', function (): void {
    $w = AI::world();
    $file = AI::pdf($w);
    $run = AI::ask($w, 'usps', ['file' => $file->ulid]);
    expect($run->state->value)->toBe('done')->and($run->set_aside_micros)->toBe(AI::MUCH)->and($run->sent_fields['file.pdf'] ?? null)->toBe($file->size_bytes)
        ->and(AI::fake()->requests[0]->pdf)->toStartWith('%PDF-')->and(AI::fake()->requests[0]->instructions)->toContain('A PDF comes with the data');

    AI::ask($w);
    expect(AI::fake()->requests[1]->pdf)->toBeNull();   // never again by itself
});

it('a PDF that would cost more than one draft may is not sent', function (): void {
    $w = AI::world();
    $file = AI::pdf($w);
    AI::limits(AI::MUCH, AI::MUCH, 1_000_000);
    AI::fake()->countedInput = 600_000;   // 1.20 USD of reading
    $run = AI::ask($w, 'usps', ['file' => $file->ulid]);
    expect($run->state->value)->toBe('refused')->and($run->failure_code)->toBe('run_too_expensive')->and($run->cost_micros)->toBe(0)->and(AI::fake()->requests)->toBe([]);
});

it('not a PDF, too large, another brand\'s, deleted, or gone from the store: not sent', function (): void {
    $w = AI::world();
    $ask = fn (string $ulid) => AI::call($w, 'POST', 'usps', ['file' => $ulid]);
    $ask(AI::pdf($w, mime: 'image/png')->ulid)->assertStatus(422)->assertJsonPath('errors.0.code', 'ai.file_not_pdf');
    $ask(AI::pdf($w, size: 20 * 1024 * 1024 + 1)->ulid)->assertStatus(422)->assertJsonPath('errors.0.code', 'ai.file_too_large');
    $ask(AI::pdf(['agency' => $w['otherAgency'], 'brand' => $w['otherBrand']])->ulid)->assertNotFound();
    $ask(AI::pdf(['agency' => $w['agency'], 'brand' => Brand::factory()->forAgency($w['agency']->id)->createOne()])->ulid)->assertNotFound();   // the same agency's
    $deleted = AI::pdf($w);
    $deleted->delete();
    $ask($deleted->ulid)->assertNotFound();
    expect(AiRun::query()->withoutGlobalScopes()->count())->toBe(0);

    $lying = AI::ask($w, 'usps', ['file' => AI::pdf($w, 'GIF89a not a pdf')->ulid]);
    expect($lying->failure_code)->toBe('file_not_pdf')->and($lying->cost_micros)->toBe(0);
    $gone = AI::pdf($w);
    Storage::disk('media')->delete($gone->storage_key);
    expect(AI::ask($w, 'usps', ['file' => $gone->ulid])->failure_code)->toBe('file_gone')->and(AI::fake()->requests)->toBe([]);
});
