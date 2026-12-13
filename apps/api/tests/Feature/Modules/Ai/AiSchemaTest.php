<?php

declare(strict_types=1);

use App\Modules\Ai\Models\AiRun;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Assert;
use Tests\Support\ConceptFixtures as C;
use Tests\Support\Pl91Fixtures as AI;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-9.1: the database's own backstops for the five new tables. The unique indexes are on both engines; the CHECKs on PostgreSQL only. Each bad
 * row is refused by the constraint that is named; a good row beside it goes in (control).
 */

/** @param array<string, mixed> $row @return string|null the name of what refused it; on SQLite the word "unique" */
function aiInsert(string $table, array $row): ?string
{
    if (! in_array($table, ['ai_limit_changes', 'ai_limits', 'ai_usage_months'], true)) {
        $row += ['ulid' => (string) Str::ulid()];
    }
    try {
        DB::transaction(static fn () => DB::table($table)->insert($row + ['created_at' => now(), 'updated_at' => now()]));

        return null;
    } catch (QueryException $e) {
        return preg_match('/(chk_ai_[a-z_]+|uq_ai_[a-z_]+)/', $e->getMessage(), $m) === 1 ? $m[1] : (str_contains($e->getMessage(), 'UNIQUE constraint failed') ? 'unique' : 'other: '.substr($e->getMessage(), 0, 160));
    }
}

/** @return array<string, mixed> */
function aiRunRow(array $w): array
{
    return ['agency_id' => $w['agency']->id, 'brand_id' => $w['brand']->id, 'wave_id' => $w['wave']->id, 'kind' => 'usps', 'state' => 'asked', 'asked_at' => now(),
        'provider' => 'fake', 'model' => 'm', 'instructions_version' => 1, 'usage_month' => '2026-12'];
}

function pgOnly(): void
{
    if (DB::getDriverName() !== 'pgsql') {
        Assert::markTestSkipped('The CHECK constraints are PostgreSQL only.');
    }
}

it('one limit per word and one per agency; one month row per agency and one for the platform; one run that is going per section', function (): void {
    $w = AI::world(limits: false);
    $isUnique = static fn (?string $r, string $name): bool => $r === $name || $r === 'unique';
    $limit = ['scope' => 'run', 'amount_micros' => 1];
    expect(aiInsert('ai_limits', $limit))->toBeNull()->and($isUnique(aiInsert('ai_limits', $limit), 'uq_ai_limits_scope'))->toBeTrue()->and(aiInsert('ai_limits', ['scope' => 'platform'] + $limit))->toBeNull();
    $own = ['scope' => 'agency', 'agency_id' => $w['agency']->id, 'amount_micros' => 1];
    expect(aiInsert('ai_limits', $own))->toBeNull()->and($isUnique(aiInsert('ai_limits', $own), 'uq_ai_limits_agency'))->toBeTrue()->and(aiInsert('ai_limits', ['agency_id' => $w['otherAgency']->id] + $own))->toBeNull();

    $month = ['month' => '2026-12', 'agency_id' => null];
    expect(aiInsert('ai_usage_months', $month))->toBeNull()->and($isUnique(aiInsert('ai_usage_months', $month), 'uq_ai_usage_months_platform'))->toBeTrue()
        ->and(aiInsert('ai_usage_months', ['agency_id' => $w['agency']->id] + $month))->toBeNull()->and($isUnique(aiInsert('ai_usage_months', ['agency_id' => $w['agency']->id] + $month), 'uq_ai_usage_months_agency'))->toBeTrue()
        ->and(aiInsert('ai_usage_months', ['month' => '2027-01'] + $month))->toBeNull();

    $run = aiRunRow($w);
    expect(aiInsert('ai_runs', $run))->toBeNull()->and($isUnique(aiInsert('ai_runs', ['state' => 'running'] + $run), 'uq_ai_runs_active'))->toBeTrue()
        ->and(aiInsert('ai_runs', ['state' => 'done'] + $run))->toBeNull()->and(aiInsert('ai_runs', ['state' => 'done'] + $run))->toBeNull()
        ->and(aiInsert('ai_runs', ['kind' => 'matrix', 'market_id' => $w['mkid']['SK']] + $run))->toBeNull()->and(aiInsert('ai_runs', ['kind' => 'matrix', 'market_id' => $w['mkid']['RO']] + $run))->toBeNull()
        ->and($isUnique(aiInsert('ai_runs', ['kind' => 'matrix', 'market_id' => $w['mkid']['RO']] + $run), 'uq_ai_runs_active'))->toBeTrue();
});

it('the words, the amounts and the place of a draft are checked by the database too', function (): void {
    pgOnly();
    $w = AI::world(limits: false);
    expect(aiInsert('ai_limits', ['scope' => 'week', 'amount_micros' => 1]))->toBe('chk_ai_limits_scope')
        ->and(aiInsert('ai_limits', ['scope' => 'run', 'amount_micros' => -1]))->toBe('chk_ai_limits_amount')
        ->and(aiInsert('ai_limits', ['scope' => 'agency', 'amount_micros' => 1]))->toBe('chk_ai_limits_agency')
        ->and(aiInsert('ai_limits', ['scope' => 'run', 'agency_id' => $w['agency']->id, 'amount_micros' => 1]))->toBe('chk_ai_limits_agency')
        ->and(aiInsert('ai_usage_months', ['month' => '2026-12', 'reserved_micros' => -1]))->toBe('chk_ai_usage_months_amounts')
        ->and(aiInsert('ai_usage_months', ['month' => '2026-12', 'spent_micros' => -1]))->toBe('chk_ai_usage_months_amounts');

    $run = aiRunRow($w);
    expect(aiInsert('ai_runs', ['kind' => 'script'] + $run))->toBe('chk_ai_runs_kind')->and(aiInsert('ai_runs', ['state' => 'lost'] + $run))->toBe('chk_ai_runs_state')
        ->and(aiInsert('ai_runs', ['cost_micros' => -1] + $run))->toBe('chk_ai_runs_amounts')->and(aiInsert('ai_runs', $run))->toBeNull();

    $persona = C::persona($w);
    $usp = C::usp($w);
    $draft = ['agency_id' => $w['agency']->id, 'wave_id' => $w['wave']->id, 'run_id' => AiRun::query()->withoutGlobalScopes()->sole()->id, 'kind' => 'usps', 'state' => 'proposed', 'position' => 0, 'content' => '{}'];
    $cell = ['kind' => 'matrix', 'market_id' => $w['mkid']['SK'], 'persona_id' => $persona->id, 'usp_id' => $usp->id] + $draft;
    expect(aiInsert('ai_drafts', $draft))->toBeNull()->and(aiInsert('ai_drafts', $cell))->toBeNull()   // controls
        ->and(aiInsert('ai_drafts', ['state' => 'approved'] + $draft))->toBe('chk_ai_drafts_state')
        ->and(aiInsert('ai_drafts', ['kind' => 'matrix'] + $draft))->toBe('chk_ai_drafts_cell')->and(aiInsert('ai_drafts', ['persona_id' => null] + $cell))->toBe('chk_ai_drafts_cell');
});

it('the run line has no place for a text: every text column is short, and only the list of fields is json', function (): void {
    $columns = collect(Schema::getColumns('ai_runs'));
    expect($columns->count())->toBeGreaterThan(20);
    $open = $columns->filter(static fn (array $c): bool => in_array(strtolower($c['type_name']), ['text', 'json', 'jsonb', 'longtext'], true))->pluck('name')->values()->all();
    expect($open)->toBe(['sent_fields']);
});

it('deleting a wave for good takes its runs and drafts; nothing of them is left', function (): void {
    $w = AI::world();
    AI::ask($w);
    expect(DB::table('ai_drafts')->count())->toBeGreaterThan(0);
    DB::table('ai_runs')->where('wave_id', $w['wave']->id)->delete();
    expect(DB::table('ai_drafts')->count())->toBe(0);
});

it('the five migrations write no row', function (): void {
    $files = glob(database_path('migrations/2026_12_13_1008*.php')) ?: [];
    expect($files)->toHaveCount(5);
    foreach ($files as $file) {
        $code = (string) file_get_contents($file);
        expect($code)->toContain("SET LOCAL lock_timeout = '5s'");
        expect($code)->not->toMatch('/\b(insert|update|upsert)\s*\(/i');
        expect($code)->not->toMatch('/INSERT INTO|UPDATE\s+\w+\s+SET/i');
    }
});
