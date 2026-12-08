<?php

declare(strict_types=1);

use App\Modules\Editing\Console\SweepEditingUploads;
use App\Modules\Editing\Models\BrandEditingKitFile;
use App\Modules\Editing\Models\EditingAd;
use App\Modules\Editing\Models\EditingAdVersion;
use App\Modules\Editing\Services\EditingAdSweeper;
use App\Modules\Erasure\Execution\ErasureEngine;
use App\Modules\Erasure\Subject\SubjectNotErasable;
use App\Modules\Erasure\Subject\SubjectSet;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\Pl63Video;
use Tests\Support\Pl71Fixtures as F;
use Tests\Support\Pl72Fixtures as A;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-7.2 step c (the sweeper, a NEW command `editing:uploads-sweep`, every fifteen minutes, no overlap; the footage sweeper is not
 * changed) and step h (erasure): a creator's erasure wipes the file name and time of every ad version of her jobs and keeps the ads and
 * their files; an editor and an agency person are refused by the engine (PL-7.1 change 6) and nothing changes; a version whose uploader's
 * account is gone shows no uploader ("a former team member").
 */

function pl72Sweep(bool $dry = false): array
{
    return app(EditingAdSweeper::class)->run($dry);
}

/** @return array<string, string> a fingerprint of every editing table */
function pl72EditingRows(): array
{
    $out = [];
    foreach (['editing_jobs', 'editing_job_messages', 'editing_ads', 'editing_ad_versions', 'wave_editing_settings', 'brand_editing_kit_files'] as $t) {
        $out[$t] = md5((string) json_encode(DB::table($t)->orderBy('id')->get()));
    }

    return $out;
}

it('the sweeper is registered every fifteen minutes without overlap; the footage sweeper is still there unchanged', function (): void {
    Artisan::call('schedule:list');
    $events = collect(app(Schedule::class)->events());
    $mine = $events->filter(fn ($e) => str_contains((string) $e->command, 'editing:uploads-sweep'));
    // Distinct entries: in a fresh process the first schedule:list builds the schedule twice (see SanctumPruneExpiredScheduleTest).
    $distinct = $mine->map(fn ($e): string => $e->command.'|'.$e->expression.'|'.($e->withoutOverlapping ? 'no-overlap' : 'overlap'))->unique()->values()->all();
    expect($distinct)->toHaveCount(1)->and($mine->first()?->expression)->toBe('*/15 * * * *')->and($mine->first()?->withoutOverlapping)->toBeTrue()
        ->and(array_key_exists('editing:uploads-sweep', Artisan::all()))->toBeTrue()->and(SweepEditingUploads::class)->toBeString()
        ->and($events->filter(fn ($e) => str_contains((string) $e->command, 'footage'))->count())->toBeGreaterThan(0);
});

it('with nothing to do the sweeper runs two exists queries and stops', function (): void {
    $sql = [];
    DB::listen(static function ($q) use (&$sql): void {
        $sql[] = (string) $q->sql;
    });
    expect(pl72Sweep())->toBe(['abandoned' => 0, 'finished' => 0, 'purged' => 0, 'purge_failed' => 0, 'thumbnails' => 0, 'kit_abandoned' => 0])
        ->and($sql)->toHaveCount(2)->and(implode(' ', $sql))->toContain('exists');
});

it('an ad upload nobody touched for seven days is aborted and its parts removed; dry run only counts; a fresh one is left (control)', function (): void {
    $w = A::claimed();
    [$old, $fresh] = array_column(A::ads($w), 'id');
    $stale = (string) A::start($w, (string) $old, 5000)->json('data.upload');
    $live = (string) A::start($w, (string) $fresh, 5000)->json('data.upload');
    A::version($stale)->forceFill(['expires_at' => Carbon::now()->subMinute()])->save();

    expect(pl72Sweep(true)['abandoned'])->toBe(1)->and(A::version($stale)->status)->toBe('uploading');
    expect(pl72Sweep()['abandoned'])->toBe(1);
    expect(A::version($stale)->status)->toBe('aborted')->and(A::version($stale)->object_deleted_at)->not->toBeNull()->and(A::version($stale)->number)->toBeNull()
        ->and(A::version($live)->status)->toBe('uploading')->and(A::store()->openUploads())->toBe(1);
    expect(pl72Sweep()['abandoned'])->toBe(0);   // idempotent
});

it('an ad upload stuck in finishing for 30 minutes is finished by the sweeper (kept, given its number); a recent one is left', function (): void {
    $w = A::claimed();
    $ad = (string) A::ads($w)[0]['id'];
    $bytes = Pl63Video::bytes();
    $up = (string) A::start($w, $ad, strlen($bytes))->json('data.upload');
    A::putAll($up, $bytes);
    A::version($up)->forceFill(['status' => EditingAdVersion::COMPLETING, 'last_activity_at' => Carbon::now()->subMinutes(5)])->save();
    expect(pl72Sweep()['finished'])->toBe(0)->and(A::version($up)->status)->toBe('completing');
    A::version($up)->forceFill(['last_activity_at' => Carbon::now()->subMinutes(31)])->save();
    expect(pl72Sweep()['finished'])->toBe(1)->and(A::version($up)->status)->toBe('uploaded')->and(A::version($up)->number)->toBe(1)
        ->and(A::ad($ad)->current_version_id)->toBe(A::version($up)->id);
});

it('the objects of an aborted upload whose removal failed are removed by a later run', function (): void {
    $w = A::claimed();
    $up = (string) A::start($w, (string) A::ads($w)[0]['id'], 5000)->json('data.upload');
    A::store()->down = true;
    F::as($w['editor'])->deleteJson(F::url($w, "/ad-uploads/{$up}"))->assertOk();
    expect(A::version($up)->purge_after)->not->toBeNull()->and(A::version($up)->object_deleted_at)->toBeNull();
    expect(pl72Sweep()['purge_failed'])->toBe(1);
    A::store()->down = false;
    expect(pl72Sweep()['purged'])->toBe(1)->and(A::version($up)->purge_after)->toBeNull()->and(A::version($up)->object_deleted_at)->not->toBeNull();
});

it('a thumbnail left unfinished for a day is cleared (the version stays); a recent one is left', function (): void {
    $w = A::claimed();
    $id = (string) A::upload($w, (string) A::ads($w)[0]['id'])->json('data.id');
    F::as($w['editor'])->postJson(F::url($w, "/versions/{$id}/thumbnail"), ['size' => 1000])->assertCreated();
    expect(pl72Sweep()['thumbnails'])->toBe(0);
    DB::table('editing_ad_versions')->where('ulid', $id)->update(['updated_at' => Carbon::now()->subHours(25)]);
    expect(pl72Sweep()['thumbnails'])->toBe(1);
    $v = A::version($id);
    expect($v->thumb_status)->toBeNull()->and($v->thumb_object_key)->toBeNull()->and($v->status)->toBe('uploaded')->and(A::store()->openUploads())->toBe(0);
});

it('a brand-kit upload whose two days passed is aborted and removed (tech-debt row 137); a live one is left', function (): void {
    $w = F::sent();
    $url = F::url($w, "/brands/{$w['brand']->ulid}/kit/uploads");
    $old = (string) F::as($w['manager'])->postJson($url, ['filename' => 'a.mp3', 'size' => 10, 'mime' => null, 'kind' => 'music'])->assertCreated()->json('data.upload');
    $new = (string) F::as($w['manager'])->postJson($url, ['filename' => 'b.mp3', 'size' => 10, 'mime' => null, 'kind' => 'music'])->assertCreated()->json('data.upload');
    BrandEditingKitFile::query()->withoutGlobalScopes()->where('ulid', $old)->update(['expires_at' => Carbon::now()->subMinute()]);
    expect(pl72Sweep(true)['kit_abandoned'])->toBe(1)->and(BrandEditingKitFile::query()->withoutGlobalScopes()->where('ulid', $old)->value('status'))->toBe('uploading');
    expect(pl72Sweep()['kit_abandoned'])->toBe(1)
        ->and(BrandEditingKitFile::query()->withoutGlobalScopes()->where('ulid', $old)->value('status'))->toBe('aborted')
        ->and(BrandEditingKitFile::query()->withoutGlobalScopes()->where('ulid', $new)->value('status'))->toBe('uploading');
});

it('the command prints the counts and a dry run says so', function (): void {
    $this->artisan('editing:uploads-sweep', ['--dry-run' => true])->expectsOutputToContain('[dry run] abandoned 0')->assertSuccessful();
    $this->artisan('editing:uploads-sweep')->expectsOutputToContain('abandoned 0, finished 0')->assertSuccessful();
});

it('(h) a creator\'s erasure wipes the file names and times of her ads; the ads, their versions and files stay', function (): void {
    $w = A::claimed();
    $ads = A::ads($w);
    $id = (string) A::upload($w, (string) $ads[0]['id'])->json('data.id');
    $open = (string) A::start($w, (string) $ads[1]['id'], 5000)->json('data.upload');
    expect(A::version($id)->original_filename)->toBe('Creator Name ad A v1.mp4')->and(A::version($id)->file_last_modified)->not->toBeNull();
    $counts = [EditingAd::query()->withoutGlobalScopes()->count(), EditingAdVersion::query()->withoutGlobalScopes()->count()];

    (new ErasureEngine)->run(SubjectSet::resolve($w['user']));

    foreach ([$id, $open] as $u) {
        expect(A::version($u)->original_filename)->toBeNull()->and(A::version($u)->file_last_modified)->toBeNull();
    }
    expect([EditingAd::query()->withoutGlobalScopes()->count(), EditingAdVersion::query()->withoutGlobalScopes()->count()])->toBe($counts)
        ->and(A::version($id)->status)->toBe('uploaded')->and(A::store()->objects)->toHaveKey(A::version($id)->object_key)
        ->and(json_encode(A::page($w, $w['manager'])->assertOk()->json('data')))->not->toContain('Creator Name');
    F::as($w['manager'])->postJson(F::url($w, "/versions/{$id}/download"))->assertOk();
});

it('(h) an editor and an agency person are not erasable by the engine: refused, and no editing row changes', function (): void {
    $w = A::claimed();
    A::upload($w, (string) A::ads($w)[0]['id'])->assertOk();
    $rows = pl72EditingRows();
    foreach (['editor', 'manager', 'staff', 'admin'] as $who) {
        expect(fn () => (new ErasureEngine)->run(SubjectSet::resolve($w[$who])))->toThrow(SubjectNotErasable::class);
    }
    expect(pl72EditingRows())->toBe($rows);
});

it('(h) a version whose uploader\'s account is gone keeps its file and shows no uploader ("a former team member")', function (): void {
    $w = A::claimed();
    $id = (string) A::upload($w, (string) A::ads($w)[0]['id'])->json('data.id');
    EditingAdVersion::query()->withoutGlobalScopes()->where('ulid', $id)->update(['uploaded_by_user_id' => null]);   // what the foreign key does when the account goes
    $v = A::page($w, $w['manager'])->assertOk()->json('data.ads.0.versions.0');
    expect($v['id'])->toBe($id)->and($v['uploaded_by'])->toBeNull();
});
