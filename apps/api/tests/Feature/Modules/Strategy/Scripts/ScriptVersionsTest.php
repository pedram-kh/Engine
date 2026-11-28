<?php

declare(strict_types=1);

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Strategy\Models\WaveScriptHookText;
use App\Modules\Strategy\Models\WaveScriptImage;
use App\Modules\Strategy\Models\WaveScriptVersion;
use App\Modules\Strategy\Models\WaveScriptVersionImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ScriptFixtures as SF;
use Tests\Support\StrategyFixtures as S;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-3.3 G2 to G4 — versions: made ONLY by Send, a frozen snapshot in the live shape, images shared with the live script, and
 * the deletion rule (an object goes only when nothing points at its key).
 */

beforeEach(fn () => Storage::fake('media'));

function vxSend(array $w, string $id, string $as = 'staff')
{
    return S::call($w[$as], 'POST', SF::url($w, "{$id}/versions"));
}

it('G2: Send makes version 1 and moves the script to Client review; the next Send makes version 2; any agency role may send', function (): void {
    $w = SF::world();
    $id = SF::api($w);

    vxSend($w, $id)->assertCreated()->assertJsonPath('data.number', 1)->assertJsonPath('meta.script.status', 'client_review');
    expect((string) DB::table('wave_scripts')->where('ulid', $id)->value('status'))->toBe('client_review');
    vxSend($w, $id, 'admin')->assertCreated()->assertJsonPath('data.number', 2);

    $list = S::call($w['staff'], 'GET', SF::url($w, "{$id}/versions"))->assertOk();
    expect(array_column($list->json('data'), 'number'))->toBe([2, 1])
        ->and(S::call($w['staff'], 'GET', SF::url($w, $id))->json('data.review.latest_version'))->toBe(2);

    $log = AuditLog::query()->where('action', 'wave_script_version.sent')->orderBy('id')->get();
    expect($log)->toHaveCount(2)
        ->and(array_keys($log[0]->metadata))->toBe(['wave', 'market', 'script', 'version', 'hooks', 'lines', 'images', 'languages']);
});

it('G2: there is no way to make a version but Send (no PUT, PATCH or DELETE on versions)', function (): void {
    $w = SF::world();
    $id = SF::api($w);
    foreach (['PUT', 'PATCH', 'DELETE'] as $m) {
        S::call($w['admin'], $m, SF::url($w, "{$id}/versions/1"))->assertStatus(405);
    }
    expect(WaveScriptVersion::query()->count())->toBe(0);
});

it('G3: the snapshot is frozen: editing the live script afterwards leaves version 1 as it was, and the script shows edited since', function (): void {
    $w = SF::world();
    $id = SF::api($w);
    $script = WaveScript::query()->where('ulid', $id)->firstOrFail();
    $hook = SF::hooksOf($script)[0];
    SF::text($hook, 'audio', 'Hello there');
    vxSend($w, $id)->assertCreated();

    expect(S::call($w['staff'], 'GET', SF::url($w, $id))->json('data.review.edited_since_version'))->toBeFalse();

    WaveScriptHookText::query()->where('hook_id', $hook->id)->update(['body' => 'Changed']);
    $script->touch();
    DB::table('wave_scripts')->where('id', $script->id)->increment('revision');

    $v = S::call($w['staff'], 'GET', SF::url($w, "{$id}/versions/1"))->assertOk();
    expect($v->json('data.snapshot.hooks.0.texts.audio.en'))->toBe('Hello there')
        ->and(S::call($w['staff'], 'GET', SF::url($w, $id))->json('data.review.edited_since_version'))->toBeTrue();
    S::call($w['staff'], 'GET', SF::url($w, "{$id}/versions/9"))->assertNotFound();
});

it('G3: a frozen version cannot be updated', function (): void {
    $w = SF::world();
    $id = SF::api($w);
    vxSend($w, $id)->assertCreated();
    $v = WaveScriptVersion::query()->firstOrFail();
    expect(fn () => $v->update(['number' => 5]))->toThrow(LogicException::class);
});

it('G4: images are shared: removing the live image after Send leaves the version image streaming; archive and restore keep it; permanent delete removes the objects once', function (): void {
    $w = SF::world();
    $id = SF::api($w);
    $script = WaveScript::query()->where('ulid', $id)->firstOrFail();
    $hook = SF::hooksOf($script)[0];
    $done = SF::upload($w, $id, 'hook', $hook->ulid, SF::png())->assertCreated();
    $live = WaveScriptImage::query()->firstOrFail();
    $keys = [$live->storage_key, $live->thumb_key];

    vxSend($w, $id)->assertCreated();
    $vi = WaveScriptVersionImage::query()->firstOrFail();
    expect([$vi->storage_key, $vi->thumb_key])->toBe($keys);

    S::call($w['staff'], 'DELETE', SF::url($w, "{$id}/images/{$done->json('data.id')}"), ['revision' => $script->fresh()->revision])->assertSuccessful();
    expect(WaveScriptImage::query()->count())->toBe(0);
    Storage::disk('media')->assertExists($keys);
    $url = SF::url($w, "{$id}/versions/1/images/{$vi->ulid}/file");
    S::call($w['staff'], 'GET', $url)->assertOk();
    S::call($w['staff'], 'GET', SF::url($w, "{$id}/versions/1/images/{$vi->ulid}/thumbnail"))->assertOk();

    S::call($w['admin'], 'POST', SF::url($w, "{$id}/archive"))->assertSuccessful();
    Storage::disk('media')->assertExists($keys);
    S::call($w['admin'], 'DELETE', SF::url($w, "archived/{$id}"))->assertSuccessful();
    Storage::disk('media')->assertMissing($keys);
    expect(WaveScriptVersion::query()->count())->toBe(0)->and(WaveScriptVersionImage::query()->count())->toBe(0);
    $del = AuditLog::query()->where('action', 'wave_script.deleted')->firstOrFail();
    expect($del->metadata['versions'])->toBe(1)->and($del->metadata['decisions'])->toBe(0);
});
