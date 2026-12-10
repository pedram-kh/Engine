<?php

declare(strict_types=1);

use App\Modules\Strategy\Enums\UspColor;
use App\Modules\Strategy\Models\WavePersona;
use App\Modules\Strategy\Models\WavePersonaAngle;
use App\Modules\Strategy\Models\WaveUsp;
use App\Modules\Waves\Database\Factories\WaveFactory;
use App\Modules\Waves\Models\Wave;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-2.1 — P1 (the four migrations, up and down), L2 and L4 (the unique-index belts), T3 and U1 (the composite foreign
 * keys), C5 (RESTRICT). A statement expected to fail runs inside a nested transaction (a savepoint): on PostgreSQL a
 * failed statement aborts the surrounding transaction, on SQLite it does not. These tests run on both.
 */

/**
 * @param  Closure(): mixed  $fn
 */
function strategySavepoint(Closure $fn): Closure
{
    return fn (): mixed => DB::transaction($fn);
}

it('P1: creates the three tables with the planned columns and the nullable audience title on waves', function (): void {
    expect(Schema::hasColumns('wave_usps', [
        'id', 'ulid', 'agency_id', 'wave_id', 'color_key', 'position', 'title', 'explainer', 'creative_angle', 'copy_seed', 'created_at', 'updated_at',
    ]))->toBeTrue()
        ->and(Schema::hasColumns('wave_personas', [
            'id', 'ulid', 'agency_id', 'wave_id', 'market_id', 'slot', 'code', 'title', 'name', 'pronoun', 'summary', 'core_job', 'need',
            'drivers', 'goals', 'self_talk', 'barriers', 'created_at', 'updated_at',
        ]))->toBeTrue()
        ->and(Schema::hasColumns('wave_persona_angles', [
            'id', 'ulid', 'agency_id', 'wave_id', 'persona_id', 'usp_id', 'explanation', 'origin', 'created_at', 'updated_at',
        ]))->toBeTrue()
        ->and(Schema::hasColumn('waves', 'usp_audience_title'))->toBeTrue();

    // No user column anywhere (who did it is in the audit log), and no avatar column.
    foreach (['wave_usps', 'wave_personas', 'wave_persona_angles'] as $table) {
        expect(Schema::hasColumn($table, 'created_by_user_id'))->toBeFalse()
            ->and(Schema::hasColumn($table, 'updated_by_user_id'))->toBeFalse();
    }
    expect(Schema::hasColumn('wave_personas', 'avatar'))->toBeFalse();

    // Existing waves keep a null title: the column has no default.
    expect(Wave::query()->findOrFail(Wave::factory()->create()->id)->usp_audience_title)->toBeNull();
});

it('P1: the strategy migrations run down and up again, PL-3.2b ones included (and the scripts carry no language column)', function (): void {
    $names = [
        '2026_11_20_100000_add_usp_audience_title_to_waves',
        '2026_11_20_100001_create_wave_usps_table',
        '2026_11_20_100002_create_wave_personas_table',
        '2026_11_20_100003_create_wave_persona_angles_table',
        // PL-2.2: the cells table depends on wave_personas and wave_usps, so it goes down first.
        '2026_11_21_100000_add_market_unique_to_wave_personas',
        '2026_11_21_100001_create_wave_matrix_cells_table',
        // PL-2.3: the concept tables depend on wave_personas and wave_usps (and the children on wave_concepts), so they go down first.
        '2026_11_21_200001_create_wave_concepts_table',
        '2026_11_21_200002_create_wave_concept_usps_table',
        '2026_11_21_200003_create_wave_concept_images_table',
        '2026_11_21_200004_create_wave_concept_links_table',
        '2026_11_21_200005_create_wave_concept_decisions_table',
        // PL-3.1: the creator slots reference wave_personas (composite foreign key), the decisions reference the slots.
        '2026_11_23_100000_create_wave_creators_table',
        '2026_11_23_100001_create_wave_creator_decisions_table',
        // PL-3.2a: the scripts reference the slots (composite foreign key, which needs the new unique key), the hooks the scripts, the texts the hooks.
        '2026_11_24_100000_add_creator_key_to_wave_creators',
        '2026_11_24_100002_create_wave_scripts_table',
        '2026_11_24_100003_create_wave_script_hooks_table',
        '2026_11_24_100004_create_wave_script_hook_texts_table',
        // PL-3.2b: the market languages reference the markets; the lines the scripts; the line texts and the B-roll the lines; the images the hooks AND the lines.
        '2026_11_26_100000_create_wave_market_script_languages_table',
        '2026_11_26_100001_create_wave_script_lines_table',
        '2026_11_26_100002_create_wave_script_line_texts_table',
        '2026_11_26_100003_create_wave_script_broll_table',
        '2026_11_26_100004_create_wave_script_images_table',
        // PL-3.3: status on scripts, versions (and their images) and decisions, `script_id` on notes, `created_from_wave_id` on waves, the copy tables.
        '2026_11_28_100000_add_status_to_wave_scripts',
        '2026_11_28_100001_create_wave_script_versions_tables',
        '2026_11_28_100002_create_wave_script_decisions_table',
        '2026_11_28_100003_add_script_id_to_wave_strategy_notes',
        '2026_11_28_100004_add_created_from_to_waves',
        '2026_11_28_100005_create_wave_copy_tables',
        // PL-4.2: the sharing tables point at the slots, the concepts and the waves, so they go down first and come up last.
        '2026_12_01_100000_create_wave_client_shares_table',
        '2026_12_01_100001_create_wave_client_creators_table',
        '2026_12_01_100002_create_wave_client_concepts_table',
        '2026_12_01_100003_create_client_section_views_table',
        '2026_12_01_100004_create_client_notifications_table',
        // PL-5.1: the copies, the comments (point at the copies), the answers (point at the comments and the copies), the mail marks, the note parent.
        '2026_12_02_100000_create_wave_concept_versions_tables',
        '2026_12_02_100001_create_wave_client_comments_table',
        '2026_12_02_100002_create_wave_client_answers_table',
        '2026_12_02_100003_create_agency_activity_mail_marks_table',
        '2026_12_02_100004_add_parent_note_id_to_wave_strategy_notes',
        // PL-6.2: the hand-off tables point at the slots, the scripts and the script versions, so they go down first and come up last.
        '2026_12_03_100000_create_wave_handoff_settings_table',
        '2026_12_03_100001_create_handoff_briefs_table',
        '2026_12_03_100002_create_handoff_brief_versions_tables',
        '2026_12_03_100003_create_handoff_brief_reminders_table',
        // PL-6.3: the footage tables point at the briefs and the scripts, so they go down first of these and come up last. The widening of the reminder kinds is Postgres-only (a no-op here).
        '2026_12_04_100000_create_footage_submissions_table',
        '2026_12_04_100001_create_footage_slots_table',
        '2026_12_04_100002_create_footage_clips_table',
        '2026_12_04_100003_widen_handoff_brief_reminders_kind',
        // PL-6X.1: the creator's extra files point at the footage submissions and the scripts; the widened container CHECK sits on footage_clips.
        '2026_12_05_100007_create_footage_extras_table',
        '2026_12_05_100008_widen_footage_clips_container',
        // PL-7.1: the editing jobs point at the briefs, the footage submissions and the script versions; the messages at the jobs; the settings at
        // the waves; the kit files at the brands. They go down first and come up last.
        '2026_12_08_100200_create_wave_editing_settings_table',
        '2026_12_08_100201_create_editing_jobs_table',
        '2026_12_08_100202_create_editing_job_messages_table',
        '2026_12_08_100203_create_brand_editing_kit_files_table',
        // PL-7.2: the ads and their versions point at the editing jobs: down first, up last.
        '2026_12_08_100300_create_editing_ads_table',
        '2026_12_08_100301_create_editing_ad_versions_table',
        // PL-7.3: rounds point at the jobs; decisions and comments at the ads, the versions and the rounds: down first, up last.
        '2026_12_09_100400_create_editing_rounds_table',
        '2026_12_09_100401_create_editing_ad_decisions_table',
        '2026_12_09_100402_create_editing_comments_table',
    ];
    // PL-8 Stage 1 Part 1: the client batches, their items (point at the ads and the versions), drafts, submissions, and the client columns
    // on comments, decisions and rounds: down first, up last. PostgreSQL only: their down() drops a foreign key by name, which SQLite cannot
    // do, and SQLite does not refuse dropping a table others point at (the round trip passed there without them).
    if (DB::connection()->getDriverName() === 'pgsql') {
        array_push(
            $names,
            '2026_12_09_100403_add_parent_id_to_editing_comments_table',
            '2026_12_09_100500_create_client_ad_batches_table',
            '2026_12_09_100501_create_client_ad_batch_items_table',
            '2026_12_09_100502_create_client_ad_drafts_table',
            '2026_12_09_100503_create_client_ad_submissions_table',
            '2026_12_09_100504_add_client_audience_to_editing_comments_table',
            '2026_12_09_100505_add_client_submission_to_editing_ad_decisions_table',
            '2026_12_09_100506_add_client_feedback_to_editing_rounds_table',
        );
    }
    $new = ['wave_market_script_languages', 'wave_script_lines', 'wave_script_line_texts', 'wave_script_broll', 'wave_script_images', 'wave_script_versions', 'wave_script_version_images', 'wave_script_decisions', 'wave_copies', 'wave_copy_images'];
    foreach ($new as $table) {
        expect(Schema::hasTable($table))->toBeTrue("{$table} exists before the rollback");
    }
    // Ruling 9: no unused column. The script has no language; the language lives on the market, the line text and the hook text.
    expect(Schema::hasColumn('wave_scripts', 'language'))->toBeFalse();
    foreach (array_reverse($names) as $name) {
        (require database_path("migrations/{$name}.php"))->down();
    }
    expect(Schema::hasTable('wave_usps'))->toBeFalse()
        ->and(Schema::hasTable('wave_personas'))->toBeFalse()
        ->and(Schema::hasTable('wave_persona_angles'))->toBeFalse()
        ->and(Schema::hasTable('wave_concepts'))->toBeFalse()
        ->and(Schema::hasTable('wave_concept_decisions'))->toBeFalse()
        ->and(Schema::hasColumn('waves', 'usp_audience_title'))->toBeFalse();
    foreach ($new as $table) {
        expect(Schema::hasTable($table))->toBeFalse("{$table} is gone after the rollback");
    }

    foreach ($names as $name) {
        (require database_path("migrations/{$name}.php"))->up();
    }
    expect(Schema::hasTable('wave_usps'))->toBeTrue()
        ->and(Schema::hasTable('wave_personas'))->toBeTrue()
        ->and(Schema::hasTable('wave_persona_angles'))->toBeTrue()
        ->and(Schema::hasTable('wave_concepts'))->toBeTrue()
        ->and(Schema::hasTable('wave_concept_decisions'))->toBeTrue()
        ->and(Schema::hasColumn('waves', 'usp_audience_title'))->toBeTrue()
        ->and(Schema::hasColumn('wave_scripts', 'language'))->toBeFalse();
    foreach ($new as $table) {
        expect(Schema::hasTable($table))->toBeTrue("{$table} is back after up()");
    }
});

it('L2: unique (wave_id, color_key) refuses a duplicate colour and a seventh row cannot exist; another wave is free', function (): void {
    $wave = Wave::factory()->create();
    foreach (UspColor::cases() as $i => $color) {
        WaveUsp::factory()->create(['wave_id' => $wave->id, 'color_key' => $color, 'position' => $i + 1]);
    }

    expect(strategySavepoint(fn () => WaveUsp::factory()->create(['wave_id' => $wave->id, 'color_key' => UspColor::Violet, 'position' => 7])))
        ->toThrow(UniqueConstraintViolationException::class);
    // Any seventh row needs a colour already taken (the six keys are all used).
    expect(WaveUsp::query()->where('wave_id', $wave->id)->count())->toBe(6);

    $other = Wave::factory()->create();
    WaveUsp::factory()->create(['wave_id' => $other->id, 'color_key' => UspColor::Violet]);
    expect(WaveUsp::query()->where('wave_id', $other->id)->count())->toBe(1);
});

it('L4: unique (wave_id, market, slot) refuses a duplicate slot; another market and another wave are free', function (): void {
    $wave = Wave::factory()->withMarkets(WaveFactory::singleCountryMarkets(['SK', 'RO']))->create();
    WavePersona::factory()->create(['wave_id' => $wave->id, 'market_id' => WaveFactory::marketId($wave, 'SK'), 'slot' => 3, 'code' => 'SK3']);

    expect(strategySavepoint(fn () => WavePersona::factory()->create(['wave_id' => $wave->id, 'market_id' => WaveFactory::marketId($wave, 'SK'), 'slot' => 3, 'code' => 'SKX'])))
        ->toThrow(UniqueConstraintViolationException::class);

    WavePersona::factory()->create(['wave_id' => $wave->id, 'market_id' => WaveFactory::marketId($wave, 'RO'), 'slot' => 3, 'code' => 'RO3']);
    WavePersona::factory()->create(['slot' => 3, 'code' => 'SK3']);
    expect(WavePersona::query()->count())->toBe(3);
});

it('L4: unique (wave_id, market, code) refuses a duplicate code in a market, the same code in another market is free', function (): void {
    $wave = Wave::factory()->withMarkets(WaveFactory::singleCountryMarkets(['SK', 'RO']))->create();
    WavePersona::factory()->create(['wave_id' => $wave->id, 'market_id' => WaveFactory::marketId($wave, 'SK'), 'slot' => 1, 'code' => 'B2B']);

    expect(strategySavepoint(fn () => WavePersona::factory()->create(['wave_id' => $wave->id, 'market_id' => WaveFactory::marketId($wave, 'SK'), 'slot' => 2, 'code' => 'B2B'])))
        ->toThrow(UniqueConstraintViolationException::class);

    WavePersona::factory()->create(['wave_id' => $wave->id, 'market_id' => WaveFactory::marketId($wave, 'RO'), 'slot' => 1, 'code' => 'B2B']);
    expect(WavePersona::query()->count())->toBe(2);
});

it('T3: the composite foreign keys refuse an angle whose USP or persona is in another wave (DB level)', function (): void {
    $waveA = Wave::factory()->create();
    $persona = WavePersona::factory()->create(['wave_id' => $waveA->id, 'agency_id' => $waveA->agency_id]);
    $uspOfB = WaveUsp::factory()->create();   // its own wave
    $uspOfA = WaveUsp::factory()->create(['wave_id' => $waveA->id, 'agency_id' => $waveA->agency_id]);

    $row = fn (int $uspId, int $personaId, int $waveId): array => [
        'ulid' => (string) Str::ulid(), 'agency_id' => $waveA->agency_id, 'wave_id' => $waveId,
        'persona_id' => $personaId, 'usp_id' => $uspId, 'explanation' => 'x', 'origin' => 'manual',
        'created_at' => now(), 'updated_at' => now(),
    ];

    expect(strategySavepoint(fn () => DB::table('wave_persona_angles')->insert($row($uspOfB->id, $persona->id, $waveA->id))))
        ->toThrow(QueryException::class);
    $personaOfB = WavePersona::factory()->create();
    expect(strategySavepoint(fn () => DB::table('wave_persona_angles')->insert($row($uspOfA->id, $personaOfB->id, $waveA->id))))
        ->toThrow(QueryException::class);

    // The honest row is accepted.
    DB::table('wave_persona_angles')->insert($row($uspOfA->id, $persona->id, $waveA->id));
    expect(WavePersonaAngle::query()->count())->toBe(1);
});

it('C5: RESTRICT: a USP an angle uses, a persona with angles and a wave with strategy rows cannot be hard-deleted', function (): void {
    $angle = WavePersonaAngle::factory()->create();

    expect(strategySavepoint(fn () => DB::table('wave_usps')->where('id', $angle->usp_id)->delete()))->toThrow(QueryException::class);
    expect(strategySavepoint(fn () => DB::table('wave_personas')->where('id', $angle->persona_id)->delete()))->toThrow(QueryException::class);
    expect(strategySavepoint(fn () => DB::table('waves')->where('id', $angle->wave_id)->delete()))->toThrow(QueryException::class);
    expect(WavePersonaAngle::query()->count())->toBe(1);
});

it('P1: unique (persona_id, usp_id) refuses a second angle of a persona on one USP', function (): void {
    $angle = WavePersonaAngle::factory()->create();

    expect(strategySavepoint(fn () => WavePersonaAngle::factory()->create(['persona_id' => $angle->persona_id, 'usp_id' => $angle->usp_id])))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('P1: a new persona defaults to pronoun they and no text; colours wrap the six for slots 7 and 8', function (): void {
    $fresh = WavePersona::query()->findOrFail(WavePersona::factory()->create()->id);

    expect($fresh->pronoun->value)->toBe('they')
        ->and($fresh->drivers)->toBeNull()
        ->and($fresh->ulid)->toHaveLength(26)
        ->and(UspColor::forSlot(1))->toBe(UspColor::Violet)
        ->and(UspColor::forSlot(6))->toBe(UspColor::Pink)
        ->and(UspColor::forSlot(7))->toBe(UspColor::Violet)
        ->and(UspColor::forSlot(8))->toBe(UspColor::Green);
});

it('L9: PL-3.2a: the live-number rule is a partial unique index on the scripts, and the old full unique key is gone', function (): void {
    $indexes = collect(Schema::getIndexes('wave_scripts'))->keyBy('name');

    expect($indexes->has('unique_wave_scripts_live_wave_creator_number'))->toBeTrue()
        ->and($indexes->get('unique_wave_scripts_live_wave_creator_number')['unique'])->toBeTrue()
        ->and($indexes->get('unique_wave_scripts_live_wave_creator_number')['columns'])->toBe(['wave_id', 'creator_id', 'number'])
        ->and($indexes->has('unique_wave_scripts_wave_creator_number'))->toBeFalse();

    $sql = DB::getDriverName() === 'pgsql'
        ? (string) DB::table('pg_indexes')->where('indexname', 'unique_wave_scripts_live_wave_creator_number')->value('indexdef')
        : (string) DB::table('sqlite_master')->where('name', 'unique_wave_scripts_live_wave_creator_number')->value('sql');
    expect(strtolower($sql))->toContain('where')->and(strtolower($sql))->toContain('archived_at is null');
});
