<?php

declare(strict_types=1);

use App\Modules\Ai\Enums\AiDraftState;
use App\Modules\Ai\Features\AiEnabled;
use App\Modules\Ai\Models\AiDraft;
use App\Modules\Ai\Models\AiRun;
use App\Modules\Editing\Features\ClientAdReviewEnabled;
use App\Modules\Editing\Features\EditingEnabled;
use App\Modules\Identity\Models\User;
use App\Modules\Portal\Features\ClientOnboardingEnabled;
use App\Modules\Strategy\Features\HandoffEnabled;
use App\Modules\Strategy\Models\WaveMatrixCell;
use App\Modules\Strategy\Models\WavePersona;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Strategy\Models\WaveUsp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Laravel\Pennant\Feature;
use Tests\Support\Pl61Current;
use Tests\Support\Pl62Fixtures as F;
use Tests\Support\Pl91Fixtures as AI;
use Tests\Support\Pl92Fixtures as X;
use Tests\Support\PortalWorld;
use Tests\Support\StrategyFixtures as S;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-9.1 and 9.2: who never sees a draft, a run or a limit: the client (every reading route of the portal, with markers planted), an editor, a creator,
 * another agency. (Ruling Q11, the internal reason of a matrix cell: Strategy/Scripts/ScriptBriefInternalReasonTest.)
 */

beforeEach(fn () => Queue::fake());

/** @return array<string, string> "name" => status for every agency AI route, asked by one person */
function aiWall(array $w, User $who, string $run, string $draft): array
{
    $out = [];
    foreach (Route::getRoutes()->getRoutes() as $r) {
        $name = (string) $r->getName();
        if (! str_starts_with($name, 'ai.') || $name === 'ai.usage') {   // the month's amount is the admin's only: AiUsageTest
            continue;
        }
        $suffix = explode('/ai', $r->uri(), 2)[1];
        $suffix = ltrim(str_replace(
            ['{market}', '{run}', '{draft}', '{creator}', '{script}', '{language}'], [$w['mk']['SK'], $run, $draft, $w['slot']->ulid, $w['script']->ulid, 'sk'], $suffix,
        ), '/');
        $body = ['drafts' => [$draft], 'concept' => $w['concept'], 'speaker' => 'not_said'];
        $out[$name] = (string) AI::call($w, $r->methods()[0], $suffix, $name === 'ai.drafts.edit' ? ['title' => 'x'] : $body, $who)->getStatusCode();
    }

    return $out;
}

it('an editor, a creator and the admin of another agency get 404 or 403 on every AI route, nothing is asked, written or sent; staff gets in (control)', function (): void {
    $w = X::world();
    $w['script'] = X::written($w);
    $usps = WaveUsp::query()->withoutGlobalScopes()->count();
    Feature::activate(EditingEnabled::NAME);
    AI::fake()->then(AI::uspAnswer([['title' => 'Draft']]));
    $run = AI::ask($w);
    $draft = AI::waiting()[0];
    $editor = User::factory()->agencyEditor($w['agency'])->createOne();
    $creator = User::factory()->creator()->createOne();

    $names = ['ai.status', 'ai.usps.show', 'ai.usps.ask', 'ai.matrix.show', 'ai.matrix.ask', 'ai.concepts.show', 'ai.concepts.ask', 'ai.new-script.show', 'ai.new-script.ask',
        'ai.scripts.show', 'ai.scripts.ask', 'ai.translation.show', 'ai.translation.ask', 'ai.runs.show', 'ai.drafts.edit', 'ai.drafts.accept', 'ai.drafts.throw-away'];
    foreach (['editor' => $editor, 'creator' => $creator, 'other agency' => $w['otherAdmin']] as $who => $user) {
        $got = aiWall($w, $user, $run->ulid, $draft);
        expect(array_keys($got))->toEqualCanonicalizing($names);
        foreach ($got as $name => $status) {
            expect($status)->toBeIn(['403', '404'], "{$who}: {$name}");
        }
    }
    expect(AiRun::query()->withoutGlobalScopes()->count())->toBe(1)->and(AI::waiting())->toBe([$draft])->and(WaveUsp::query()->withoutGlobalScopes()->count())->toBe($usps)
        ->and(AiDraft::query()->withoutGlobalScopes()->sole()->content['title'] ?? null)->toBe('Draft');

    foreach (aiWall($w, $w['staff'], $run->ulid, $draft) as $name => $status) {
        expect($status)->toBeIn(['200', '202', '409', '422'], "staff: {$name}");   // control: none of them is a wall
    }
});

it('another agency\'s run and draft are not found under one\'s own wave, with their real ids', function (): void {
    $w = AI::world();
    $other = ['agency' => $w['otherAgency'], 'brand' => $w['otherBrand'], 'wave' => $w['otherWave'], 'staff' => $w['otherAdmin']] + $w;
    $w['otherBrand']->update(['description' => 'Another invented brand.']);
    AI::fake()->then(AI::uspAnswer([['title' => 'Theirs']]));
    $run = AI::ask($other);
    $draft = AI::waiting()[0];
    AI::call($w, 'GET', 'runs/'.$run->ulid)->assertNotFound();
    AI::call($w, 'PATCH', "drafts/{$draft}", ['title' => 'x'])->assertNotFound();
    AI::call($w, 'POST', 'drafts/accept', ['drafts' => [$draft]])->assertNotFound();
    AI::call($w, 'POST', 'drafts/throw-away', ['drafts' => [$draft]])->assertNotFound();
    expect(AI::waiting())->toBe([$draft]);
    AI::call($other, 'GET', 'runs/'.$run->ulid)->assertOk();   // control
});

it('THE CANARY: no reading route of the portal returns a draft, a run or a limit; what a person accepted and shared does appear (control)', function (): void {
    $w = PortalWorld::build();
    // Every flag the portal's pages need, so that they answer and are really read.
    foreach ([AiEnabled::NAME, ClientOnboardingEnabled::NAME, HandoffEnabled::NAME, EditingEnabled::NAME, ClientAdReviewEnabled::NAME] as $flag) {
        Feature::activate($flag);
    }
    AI::limits(123_450_000, 67_890_000, 11_220_000);
    $w['brand']->update(['description' => 'An invented brand.']);

    AI::fake()->then(AI::uspAnswer([['title' => 'CANARY-USP-TITLE', 'explainer' => 'CANARY-USP-EXPL', 'creative_angle' => 'CANARY-USP-ANGLE', 'copy_seed' => 'CANARY-USP-SEED'], ['title' => 'ACCEPTED-TITLE']]));
    $usps = AI::ask($w);
    expect($usps->state->value)->toBe('done');
    [, $toAccept] = AI::waiting();

    // A draft in every cell of Slovakia that has a persona and a USP, planted by hand: the walk world's own cells are written by people.
    $run = AI::going($w, ['kind' => 'matrix', 'market_id' => $w['skId'], 'state' => 'done']);
    $usp = WaveUsp::query()->withoutGlobalScopes()->where('wave_id', $w['wave']->id)->orderBy('id')->firstOrFail();
    foreach (WavePersona::query()->withoutGlobalScopes()->where('market_id', $w['skId'])->get() as $i => $p) {
        AiDraft::query()->create(['agency_id' => $w['agency']->id, 'wave_id' => $w['wave']->id, 'run_id' => $run->id, 'kind' => 'matrix', 'market_id' => $w['skId'], 'persona_id' => $p->id,
            'usp_id' => $usp->id, 'position' => $i, 'state' => AiDraftState::Proposed, 'content' => ['level' => 'priority', 'message_line' => 'CANARY-CELL-LINE', 'rationale' => 'CANARY-CELL-WHY']]);
    }
    expect(AiDraft::query()->withoutGlobalScopes()->where('kind', 'matrix')->count())->toBeGreaterThan(0);
    // PL-9.2: one draft of each new kind, at a concept, a creator and a script that the client really sees.
    $script = WaveScript::query()->withoutGlobalScopes()->where('wave_id', $w['wave']->id)->whereNotNull('wave_creator_id')->orderBy('id')->firstOrFail();
    $place = ['agency_id' => $w['agency']->id, 'wave_id' => $w['wave']->id, 'run_id' => $run->id, 'market_id' => $script->market_id, 'position' => 1, 'state' => AiDraftState::Proposed];
    $slot = ['wave_creator_id' => $script->wave_creator_id, 'script_id' => $script->id];
    AiDraft::query()->create(['kind' => 'concepts', 'persona_id' => WavePersona::query()->withoutGlobalScopes()->where('market_id', $script->market_id)->value('id'), 'content' => ['title' => 'CANARY-CONCEPT']] + $place);
    AiDraft::query()->create(['kind' => 'scripts', 'content' => ['hook_1_audio' => 'CANARY-HOOK', 'line_1_text' => 'CANARY-LINE']] + $slot + $place);
    AiDraft::query()->create(['kind' => 'translation', 'language' => 'sk', 'content' => ['line_x_text' => 'CANARY-SLOVAK'], 'checks' => ['speaker_not_said' => true]] + $slot + $place);
    AI::share($w, 'usps');
    AI::share($w, 'matrix', $w['sk']);
    AI::share($w, 'personas', $w['sk']);
    AI::call($w, 'POST', 'drafts/accept', ['drafts' => [$toAccept]])->assertOk();

    $ulid = '01HZZZZZZZZZZZZZZZZZZZZZZZ';
    // A creator and a script of the SAME creator, by name: "the first of each" is a pair only in one order of the rows.
    $params = ['wave' => $w['wave']->ulid, 'market' => $w['sk'], 'creator' => $w['creator']['Lucia Horváthová'], 'script' => $w['script']['Lucia Horváthová 1'], 'concept' => array_values($w['concept'])[0] ?? $ulid];
    $said = [];
    $ok = [];
    foreach (Route::getRoutes()->getRoutes() as $r) {
        if (! str_starts_with($r->uri(), 'api/v1/portal/') || ! in_array('GET', $r->methods(), true)) {
            continue;
        }
        $path = (string) preg_replace_callback('/\{(\w+)\}/', static fn (array $m): string => $params[$m[1]] ?? $ulid, substr($r->uri(), strlen('api/v1/portal/')));
        $answer = $w['anna']->get($path);
        $said[$r->uri()] = (string) $answer->baseResponse->getContent();
        if ($answer->getStatusCode() === 200) {
            $ok[] = substr($r->uri(), strlen('api/v1/portal/'));
        }
    }
    expect(count($said))->toBeGreaterThan(20)->and($ok)->toContain('waves/{wave}/usps')->toContain('waves/{wave}/markets/{market}/matrix')->toContain('waves/{wave}/markets/{market}/personas')->toContain('waves/{wave}/markets/{market}/creators/{creator}/scripts/{script}')->toContain('waves/{wave}/markets/{market}/concepts')->toContain('me')->toContain('home');
    $all = implode("\n", $said);
    expect($all)->toContain('ACCEPTED-TITLE');   // control: the shared USPs were really read
    foreach (['CANARY-USP-TITLE', 'CANARY-USP-EXPL', 'CANARY-USP-ANGLE', 'CANARY-USP-SEED', 'CANARY-CELL-LINE', 'CANARY-CELL-WHY', 'CANARY-CONCEPT', 'CANARY-HOOK', 'CANARY-LINE', 'CANARY-SLOVAK', 'speaker_not_said', $usps->ulid, $run->ulid, $toAccept, '"ai"', 'ai_enabled', 'sample-texts', 'limit_cents', 'nearly_used'] as $marker) {
        expect(str_contains($all, $marker))->toBeFalse("the portal said: {$marker}");
    }
    // The limits, in cents and in millionths, as whole numbers: a piece of a random id may hold the same digits.
    expect(preg_match('/\b12345\b/', '"limit":12345,'))->toBe(1);   // control: the pattern finds one
    foreach ([12345, 6789, 1122, 123450000, 67890000, 11220000] as $amount) {
        expect(preg_match('/\b'.$amount.'\b/', $all))->toBe(0, "the portal said the amount {$amount}");
    }
});

it('the client is not told that a text came from the AI: an accepted cell looks like any other', function (): void {
    $w = PortalWorld::build();
    AI::share($w, 'matrix', $w['sk']);
    $read = fn (): array => $w['anna']->get("waves/{$w['wave']->ulid}/markets/{$w['sk']}/matrix")->assertOk()->json('data');
    $before = $read();
    WaveMatrixCell::query()->withoutGlobalScopes()->where('market_id', $w['skId'])->update(['source' => 'ai']);
    expect($read())->toBe($before)->and(json_encode($before))->not->toContain('"source"');
});

it('the client is not told that a concept or a script came from the AI either: what is sent looks the same with the mark', function (): void {
    $w = PortalWorld::build();
    $page = "waves/{$w['wave']->ulid}/markets/{$w['sk']}";
    $script = "{$page}/creators/{$w['creator']['Lucia Horváthová']}/scripts/{$w['script']['Lucia Horváthová 1']}";
    $read = static fn (): array => [$w['anna']->get($script)->assertOk()->json('data'), $w['anna']->get("{$page}/concepts")->assertOk()->json('data')];
    Feature::activate(AiEnabled::NAME);   // the agency's own answers carry the marks only with the flag on: it is on here
    $before = $read();
    foreach (['wave_concepts', 'wave_script_hook_texts', 'wave_script_line_texts'] as $table) {
        expect(DB::table($table)->update(['origin' => 'ai']))->toBeGreaterThan(0, $table);
    }
    $after = $read();
    expect($after)->toBe($before);
    foreach (['"origin"', '"ai_texts"', '"from_ai"'] as $mark) {
        expect(str_contains((string) json_encode($after), $mark))->toBeFalse("the client was given {$mark}");
    }
});

it('a creator is not told that a text came from the AI: the sent brief looks the same with the mark; the agency is told (control)', function (): void {
    Mail::fake();
    $w = F::ready();
    $english = 'A spoken sentence of the draft';
    F::newApprovedVersion($w, $w['script'], $english);
    F::as($w['admin'])->postJson(F::url($w, $w['slot']), [])->assertCreated();
    $creator = User::query()->whereKey($w['creator']->user_id)->firstOrFail();
    $read = static function () use ($w, $creator): array {
        F::as($creator);
        Feature::activate(AiEnabled::NAME);
        $base = '/api/v1/creators/me/assignments';
        $test = Pl61Current::test();

        return [$test->getJson($base)->assertOk()->json('data'), $test->getJson("{$base}/{$w['assignment']->ulid}")->assertOk()->json('data'), $test->getJson("{$base}/{$w['assignment']->ulid}/brief")->assertOk()->json('data')];
    };
    $before = $read();
    expect(json_encode($before))->toContain($english);   // control: the script is in what was read
    expect(DB::table('wave_script_hook_texts')->update(['origin' => 'ai']))->toBeGreaterThan(0);
    $after = $read();
    expect($after)->toBe($before);
    foreach (['"origin"', '"ai_texts"', '"from_ai"', 'ai_enabled'] as $mark) {
        expect(str_contains((string) json_encode($after), $mark))->toBeFalse("the creator was given {$mark}");
    }
    F::as($w['admin']);
    Feature::activate(AiEnabled::NAME);
    expect((string) S::call($w['admin'], 'GET', S::u($w, "scripts/{$w['script']->ulid}"))->assertOk()->getContent())->toContain('"ai_texts":["audio:en"]');
});
