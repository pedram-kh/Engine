<?php

declare(strict_types=1);

use App\Modules\Strategy\Models\WaveConcept;
use App\Modules\Strategy\Models\WaveConceptVersion;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Strategy\Models\WaveScriptVersion;
use App\Modules\Strategy\Services\ConceptVersions;
use Database\Seeders\Pl51WalkSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-5.1 S13: the walk seeder writes every state the walk needs, through the real services; it is idempotent, refuses the real database
 * name, and uses only made-up addresses on the reserved test domain.
 */

beforeEach(function (): void {
    Mail::fake();
    Storage::fake('media');
});

it('seeds every state the walk needs', function (): void {
    $this->seed(Pl51WalkSeeder::class);

    $concepts = DB::table('wave_concepts')->pluck('status', 'title');
    expect($concepts['One Order, No Drama'])->toBe('approved')->and($concepts['The Fair Price Feast'])->toBe('changes_requested')
        ->and($concepts['Half-written idea'])->toBe('approved')->and($concepts['Late-night Bites'])->toBe('awaiting');

    $half = WaveConcept::query()->withoutGlobalScopes()->where('title', 'Half-written idea')->firstOrFail();
    $copy = WaveConceptVersion::query()->withoutGlobalScopes()->where('concept_id', $half->id)->orderByDesc('number')->firstOrFail();
    expect($copy->content_hash)->not->toBe(ConceptVersions::liveHash($half));

    $by = fn (string $subject, string $status): int => DB::table('wave_client_answers')->where('subject_kind', $subject)->where('status', $status)->count();
    expect($by('creator', 'approved'))->toBe(1)->and($by('creator', 'suggest_another'))->toBe(1)
        ->and($by('script', 'approved'))->toBeGreaterThanOrEqual(2)->and($by('script', 'changes_requested'))->toBeGreaterThanOrEqual(1)->and($by('section', 'approved'))->toBe(2)
        ->and(DB::table('wave_client_answers')->where('by_kind', 'agency_on_behalf')->count())->toBeGreaterThanOrEqual(1);

    // An earlier version approved, the newest sent and awaiting.
    $martin = WaveScript::query()->withoutGlobalScopes()->where('number', 1)->whereIn('creator_id', DB::table('creators')->where('display_name', 'Martin Kováč')->select('id'))->firstOrFail();
    $versions = array_values(WaveScriptVersion::query()->withoutGlobalScopes()->where('script_id', $martin->id)->orderBy('number')->get()->all());
    expect(count($versions))->toBeGreaterThanOrEqual(2);
    $previous = $versions[count($versions) - 2];
    $newest = $versions[count($versions) - 1];
    expect(DB::table('wave_client_answers')->where('script_version_id', $previous->id)->where('status', 'approved')->where('by_kind', 'client')->exists())->toBeTrue()
        ->and(DB::table('wave_client_answers')->where('script_version_id', $newest->id)->exists())->toBeFalse()
        ->and($newest->content)->not->toBe($previous->content); // the new version really differs (a real edit was sent)

    $threads = DB::table('wave_client_comments')->whereNull('parent_id')->where('body', 'like', 'WALK-51%')->get();
    expect($threads->count())->toBeGreaterThanOrEqual(5)->and($threads->whereNotNull('resolved_at')->count())->toBe(1)->and($threads->whereNull('resolved_at')->count())->toBeGreaterThanOrEqual(4)
        ->and($threads->pluck('anchor_kind')->unique()->sort()->values()->all())->toContain('concept', 'creator', 'picture', 'script_line')
        ->and(DB::table('wave_client_comments')->whereNotNull('parent_id')->count())->toBeGreaterThanOrEqual(1)
        ->and(DB::table('wave_client_comments')->whereNotNull('client_person_id')->distinct()->count('client_person_id'))->toBe(2);

    // The notes and their replies, the two brands' people and the other agency's person.
    expect(DB::table('wave_strategy_notes')->whereNotNull('parent_note_id')->where('body', 'like', 'CANARY_NOTE_REPLY%')->count())->toBe(1)
        ->and(DB::table('client_people')->count())->toBe(4);
});

it('uses only made-up addresses on the reserved test domain', function (): void {
    $this->seed(Pl51WalkSeeder::class);

    expect(DB::table('client_people')->pluck('email_normalized')->filter(fn ($e) => ! str_ends_with((string) $e, '@client.example.test'))->all())->toBe([])
        ->and(DB::table('wave_client_answers')->whereNotNull('behalf_client_name')->pluck('behalf_client_name')->all())->toContain('Anna Client');
});

it('is safe to run twice and writes nothing the second time', function (): void {
    $this->seed(Pl51WalkSeeder::class);
    $before = [DB::table('wave_client_answers')->count(), DB::table('wave_client_comments')->count(), DB::table('wave_concept_versions')->count()];
    $this->seed(Pl51WalkSeeder::class);

    expect([DB::table('wave_client_answers')->count(), DB::table('wave_client_comments')->count(), DB::table('wave_concept_versions')->count()])->toBe($before);
});

it('refuses outside local and testing and refuses the real database name', function (): void {
    $source = (string) file_get_contents(base_path('database/seeders/Pl51WalkSeeder.php'));
    expect($source)->toContain("app()->environment(['local', 'testing'])")->and($source)->toContain("getDatabaseName() === 'catalyst'");
    app()->detectEnvironment(fn () => 'production');
    expect(fn () => (new Pl51WalkSeeder)->run())->toThrow(RuntimeException::class);
});
