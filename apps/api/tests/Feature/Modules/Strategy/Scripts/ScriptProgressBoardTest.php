<?php

declare(strict_types=1);

use App\Modules\Boards\Services\BoardService;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Strategy\Features\CreatorsScriptsEnabled;
use App\Modules\Strategy\Models\WaveScript;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Pennant\Feature;
use Tests\Support\CreatorFixtures as F;
use Tests\Support\ScriptFixtures as SF;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-3.3 G10 (ruling 11) — "n of m scripts approved" on a wave board's cards: one grouped read, only on a wave board with all
 * flags on; a normal board makes no extra query and carries no key.
 */

function pb33Url(array $w): string
{
    return "/api/v1/agencies/{$w['agency']->ulid}/campaigns/{$w['campaign']->ulid}/board";
}

it('G10: a creator in the wave carries scripts_progress (approved of total, archived not counted); others carry none', function (): void {
    $w = F::world();
    $in = F::invitee($w['campaign']);
    F::invitee($w['campaign']);
    $slot = F::slot($w, $in);
    $a = SF::script($slot, [], 1);
    SF::script($slot, [], 1);
    $archived = SF::script($slot, [], 1);
    DB::table('wave_scripts')->where('id', $a->id)->update(['status' => 'approved']);
    DB::table('wave_scripts')->where('id', $archived->id)->update(['status' => 'approved', 'archived_at' => now(), 'wave_creator_id' => null]);

    $body = (string) $this->actingAs($w['admin'])->getJson(pb33Url($w))->assertOk()->getContent();
    expect(substr_count($body, '"scripts_progress"'))->toBe(1)->and($body)->toContain('"scripts_progress":{"approved":1,"total":2}');
});

it('G10: flag off: no key and no script query; a normal campaign board: no key and no waves or scripts query at all', function (): void {
    $w = F::world();
    $in = F::invitee($w['campaign']);
    SF::script(F::slot($w, $in), [], 1);

    Feature::deactivate(CreatorsScriptsEnabled::NAME);
    expect(str_contains((string) $this->actingAs($w['admin'])->getJson(pb33Url($w))->assertOk()->getContent(), 'scripts_progress'))->toBeFalse();

    Feature::activate(CreatorsScriptsEnabled::NAME);
    $n = $w;
    $n['campaign'] = Campaign::factory()->createOne(['agency_id' => $w['agency']->id, 'brand_id' => $w['brand']->id]);
    app(BoardService::class)->ensureBoard($n['campaign']);
    F::invitee($n['campaign']);
    $sql = [];
    DB::listen(static function ($q) use (&$sql): void {
        $sql[] = strtolower($q->sql);
    });
    $body = (string) $this->actingAs($n['admin'])->getJson(pb33Url($n))->assertOk()->getContent();
    $touching = array_filter($sql, static fn (string $q): bool => str_contains($q, 'wave_scripts') || str_contains($q, '"waves"') || str_contains($q, 'wave_creators'));
    expect(str_contains($body, 'scripts_progress'))->toBeFalse()->and($touching)->toBe([]);
});

it('G10: a wave board reads the progress with exactly ONE extra query however many creators and scripts', function (): void {
    $w = F::world();
    $count = function () use ($w): int {
        $n = 0;
        DB::listen(static function ($q) use (&$n): void {
            if (str_contains(strtolower($q->sql), 'wave_scripts')) {
                $n++;
            }
        });
        $this->actingAs($w['admin'])->getJson(pb33Url($w))->assertOk();

        return $n;
    };
    $first = F::invitee($w['campaign']);
    SF::script(F::slot($w, $first), [], 1);
    $one = $count();
    for ($i = 0; $i < 3; $i++) {
        $c = F::invitee($w['campaign']);
        $slot = F::slot($w, $c);
        SF::script($slot, [], 1);
        SF::script($slot, [], 1);
    }
    expect(WaveScript::query()->count())->toBe(7)->and($one)->toBe(1)->and($count())->toBe(1);
});

it('C8: a creator put forward to the client carries the client\'s answer (approved, not this one, awaiting) in one extra query; others carry none', function (): void {
    $w = F::world();
    $in = F::invitee($w['campaign']);
    $other = F::invitee($w['campaign']);
    $slot = F::slot($w, $in);
    F::slot($w, $other);
    SF::script($slot, [], 1);
    $row = static fn (string $status) => DB::table('wave_client_answers')->insert([
        'ulid' => (string) Str::ulid(), 'agency_id' => $w['agency']->id, 'brand_id' => $w['brand']->id, 'wave_id' => $slot->wave_id, 'market_id' => $slot->market_id, 'subject_kind' => 'creator', 'wave_creator_id' => $slot->id, 'status' => $status,
        'by_kind' => 'client', 'answered_at' => now(),
    ]);
    DB::table('wave_client_creators')->insert([
        'ulid' => (string) Str::ulid(), 'agency_id' => $w['agency']->id, 'brand_id' => $w['brand']->id, 'wave_id' => $slot->wave_id, 'market_id' => $slot->market_id,
        'wave_creator_id' => $slot->id, 'creator_id' => $in->id, 'put_forward_at' => now(), 'created_at' => now(), 'updated_at' => now(),
    ]);

    $body = fn (): string => (string) $this->actingAs($w['admin'])->getJson(pb33Url($w))->assertOk()->getContent();
    expect($body())->toContain('"client_answer":"awaiting"')->and(substr_count($body(), '"client_answer"'))->toBe(1);
    $row('changes_requested');
    expect($body())->toContain('"client_answer":"not_this_one"');
    $row('approved');
    expect($body())->toContain('"client_answer":"approved"');
});
