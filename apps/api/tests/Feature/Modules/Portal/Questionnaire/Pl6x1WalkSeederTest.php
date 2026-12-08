<?php

declare(strict_types=1);

use App\Modules\Identity\Models\User;
use Database\Seeders\Pl32WalkSeeder;
use Database\Seeders\Pl63WalkSeeder;
use Database\Seeders\Pl6x1WalkCleanupSeeder;
use Database\Seeders\Pl6x1WalkSeeder;
use Database\Seeders\Support\OnboardingScenes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeFootageStorage;
use Tests\Support\Pick;
use Tests\Support\Pl63Fixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/* PL-6X.1: the walk seeder writes the three questionnaire states and the creator extras through the product's own calls; idempotent; cleaned by its own seeder. */

function pl6x1Store(?FakeFootageStorage $set = null): FakeFootageStorage
{
    static $store = null;
    $store = $set ?? $store;

    return $store;
}

beforeEach(function (): void {
    Mail::fake();
    Storage::fake('media');
    pl6x1Store(Pl63Fixtures::store());
    $put = function (string $url, string $bytes): void {
        if (preg_match('/partNumber=(\d+)&uploadId=([\w-]+)/', $url, $m) !== 1) {
            throw new RuntimeException('A part link without a part number or an upload id.');
        }
        pl6x1Store()->putPart($m[2], (int) $m[1], $bytes);
    };
    Pl63WalkSeeder::$putPart = $put;
    OnboardingScenes::$put = $put;
});

afterEach(function (): void {
    Pl63WalkSeeder::$putPart = null;
    OnboardingScenes::$put = null;
});

function pl6x1Extras(string $local): int
{
    $user = User::query()->where('email', $local.Pl32WalkSeeder::DOMAIN)->firstOrFail();
    $creator = (int) DB::table('creators')->where('user_id', $user->id)->value('id');

    return DB::table('footage_extras')->join('footage_submissions', 'footage_submissions.id', '=', 'footage_extras.submission_id')
        ->where('footage_submissions.creator_id', $creator)->where('footage_extras.status', 'ready')->count();
}

it('seeds the three questionnaire states, a voice take on a hook, four extras for Filip and 30 for Nora', function (): void {
    $this->seed(Pl6x1WalkSeeder::class);

    $row = fn (string $brand): ?array => Pick::cols(DB::table('brand_questionnaires')->join('brands', 'brands.id', '=', 'brand_questionnaires.brand_id')->where('brands.name', $brand)->first(['brand_questionnaires.id', 'brand_questionnaires.submitted_at']));
    expect($row('Bolt Snacks'))->toBeNull();                       // unsent: no questionnaire row at all
    $half = $row('Bolt Food');
    expect($half)->not->toBeNull();
    expect($half['submitted_at'] ?? null)->toBeNull();
    $answers = DB::table('brand_questionnaire_answers')->where('questionnaire_id', $half['id'] ?? 0);
    expect($answers->count())->toBeGreaterThan(2)->and((clone $answers)->distinct()->count('answered_by_client_person_id'))->toBe(2);
    expect(DB::table('brand_questionnaires')->whereNotNull('submitted_at')->count())->toBe(1);
    expect(DB::table('brand_files')->whereNotNull('uploaded_by_client_person_id')->count())->toBeGreaterThan(0);

    expect(pl6x1Extras('filip'))->toBe(4)->and(pl6x1Extras('nora'))->toBe(30)->and(pl6x1Extras('emil'))->toBe(0)->and(pl6x1Extras('hana'))->toBe(2);
    // Emil: a voice take on one block of its own, and one beside his video on his first block (two files on one block).
    expect(DB::table('footage_clips')->where('container', 'wav')->where('status', 'uploaded')->count())->toBe(3);
    $emilSubmission = (int) DB::table('footage_submissions')->where('creator_id', (int) DB::table('creators')->where('user_id', User::query()->where('email', 'emil'.Pl32WalkSeeder::DOMAIN)->value('id'))->value('id'))->value('id');
    $lanes = DB::table('footage_slots')->where('submission_id', $emilSubmission)->whereNotNull('current_clip_id')->orderBy('id')->get(['script_id', 'kind', 'ref', 'lane'])
        ->groupBy(fn (object $r): string => $r->script_id.'|'.$r->kind.'|'.$r->ref)->map(fn ($g): array => $g->pluck('lane')->sort()->values()->all());
    expect($lanes->contains(['video', 'voice']))->toBeTrue()->and($lanes->contains(['voice']))->toBeTrue();
    // Hana: her card is in editing, so her extras are closed to her.
    $hanaCard = DB::table('board_cards')->join('board_columns', 'board_columns.id', '=', 'board_cards.column_id')
        ->join('campaign_assignments', 'campaign_assignments.id', '=', 'board_cards.assignment_id')
        ->join('creators', 'creators.id', '=', 'campaign_assignments.creator_id')
        ->where('creators.user_id', User::query()->where('email', 'hana'.Pl32WalkSeeder::DOMAIN)->value('id'))->pluck('board_columns.stage_key')->all();
    expect($hanaCard)->toBe(['in_edits']);
    // PL-7.2 walk fix B2: by the product's own "editing started" move, from Submitted (recorded, so a give-back can bring it back).
    $move = DB::table('board_card_movements')->join('board_columns', 'board_columns.id', '=', 'board_card_movements.from_column_id')
        ->where('board_card_movements.triggered_event_key', 'wave_creator.editing_started')->get(['board_columns.stage_key']);
    expect($move->pluck('stage_key')->all())->toBe(['submitted'])
        ->and(DB::table('audit_logs')->where('action', 'wave_creator.card_moved')->where('metadata->trigger', 'editing_started')->count())->toBe(1);
    foreach (pl6x1Store()->objects as $bytes) {
        expect($bytes)->not->toBe('');
    }
});

it('is idempotent: a second run writes nothing', function (): void {
    $this->seed(Pl6x1WalkSeeder::class);
    $count = fn (): array => [DB::table('footage_extras')->count(), DB::table('brand_questionnaire_answers')->count(), count(pl6x1Store()->objects), DB::table('notifications')->count()];
    $before = $count();
    $this->seed(Pl6x1WalkSeeder::class);
    expect($count())->toBe($before);
});

it('the clean-up removes the questionnaires, the extras, their objects and their notifications, keeps the rest, and is safe to run twice or first', function (): void {
    $this->seed(Pl6x1WalkCleanupSeeder::class);   // before anything: nothing to do
    $this->seed(Pl6x1WalkSeeder::class);
    $footage = DB::table('footage_clips')->count();
    expect(pl6x1Store()->objects)->not->toBeEmpty();

    $this->seed(Pl6x1WalkCleanupSeeder::class);
    foreach (['footage_extras', 'brand_questionnaires', 'brand_questionnaire_answers', 'brand_questionnaire_files', 'brand_questionnaire_uploads', 'brand_client_settings'] as $table) {
        expect(DB::table($table)->count())->toBe(0, $table);
    }
    expect(DB::table('brand_files')->whereNotNull('uploaded_by_client_person_id')->count())->toBe(0)
        ->and(DB::table('audit_logs')->where('action', 'like', 'questionnaire%')->count())->toBe(0)
        ->and(DB::table('audit_logs')->where('action', 'like', 'footage_extra.%')->count())->toBe(0)
        ->and(DB::table('notifications')->whereIn('type', ['questionnaire.submitted', 'questionnaire.changed_after_submit'])->count())->toBe(0)
        ->and(DB::table('footage_clips')->count())->toBe($footage);   // the PL-6.3 footage stays
    // Hana's card is back where the PL-6.3 walk left it.
    expect(DB::table('board_cards')->join('board_columns', 'board_columns.id', '=', 'board_cards.column_id')->where('board_columns.stage_key', 'in_edits')->count())->toBe(0)
        ->and(DB::table('board_card_movements')->where('triggered_event_key', 'wave_creator.editing_started')->count())->toBe(0)
        ->and(DB::table('audit_logs')->where('action', 'wave_creator.card_moved')->where('metadata->trigger', 'editing_started')->count())->toBe(0);
    // Only the objects of the PL-6.3 clips are left in the store.
    expect(count(pl6x1Store()->objects))->toBe(DB::table('footage_clips')->where('status', 'uploaded')->count());
    $this->seed(Pl6x1WalkCleanupSeeder::class);   // twice
});

it('refuses any environment but local and testing, and the databases named catalyst and catalyst_demo', function (): void {
    foreach (['Pl6x1WalkSeeder', 'Pl6x1WalkCleanupSeeder'] as $class) {
        $source = (string) file_get_contents(database_path("seeders/{$class}.php"));
        expect($source)->toContain("'catalyst'")->and($source)->toContain("'catalyst_demo'")->and($source)->toContain("['local', 'testing']");
    }
    $original = app()->environment();
    app()->detectEnvironment(fn (): string => 'production');
    try {
        expect(fn () => (new Pl6x1WalkSeeder)->run())->toThrow(RuntimeException::class, 'only allowed in local and testing')
            ->and(fn () => (new Pl6x1WalkCleanupSeeder)->run())->toThrow(RuntimeException::class, 'only allowed in local and testing');
    } finally {
        app()->detectEnvironment(fn (): string => $original);
    }
});
