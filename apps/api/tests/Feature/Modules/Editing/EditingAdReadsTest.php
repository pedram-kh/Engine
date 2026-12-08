<?php

declare(strict_types=1);

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Creators\Models\Creator;
use App\Modules\Editing\Models\EditingAd;
use App\Modules\Editing\Models\EditingJob;
use App\Modules\Editing\Models\WaveEditingSettings;
use App\Modules\Editing\Services\AdThumbnail;
use App\Modules\Editing\Services\EditingAdReader;
use App\Modules\Strategy\Models\WaveScript;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\FakeFootageStorage;
use Tests\Support\Pl71Fixtures as F;
use Tests\Support\Pl72Fixtures as A;
use Tests\Support\ScriptFixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-7.2 steps c and d: the thumbnail (a JPEG the browser captured, checked by its BYTES: at most 256 KiB, 16 to 640 px a side), the
 * upload page payload with the spec check (matches / outside / unknown, information only), the play, download and thumbnail links,
 * and step f: the deliverables of a wave (grouped by creator, counts per state, `ready_for_client` false with the honest reason).
 */

it('(c) a thumbnail: a real JPEG is kept with its size; the page and the deliverables say so; the link is short-lived and inline', function (): void {
    $w = A::claimed();
    $id = (string) A::upload($w, (string) A::ads($w)[0]['id'])->json('data.id');
    expect(A::page($w)->json('data.ads.0.versions.0.thumbnail'))->toBeFalse();
    A::thumbnail($w, $id, A::jpeg(180, 320))->assertOk()->assertJsonPath('data.width', 180)->assertJsonPath('data.height', 320);
    $v = A::version($id);
    expect($v->thumb_status)->toBe('ready')->and($v->thumb_object_key)->toBe($v->object_key.'-thumb')->and($v->thumb_s3_upload_id)->toBeNull()
        ->and(A::page($w)->json('data.ads.0.versions.0.thumbnail'))->toBeTrue();
    $link = F::as($w['manager'])->postJson(F::url($w, "/versions/{$id}/thumbnail/link"))->assertOk()->json('data');
    expect($link['expires_in'])->toBe(AdThumbnail::LINK_MINUTES * 60)->and($link['url'])->toContain('-thumb')->toContain('cd=inline');
    // a second picture for the same version is refused
    F::as($w['editor'])->postJson(F::url($w, "/versions/{$id}/thumbnail"), ['size' => 100])->assertStatus(409)->assertJsonPath('errors.0.code', 'editing.thumbnail_exists');
});

it('(c) a thumbnail that is not a JPEG of the allowed size is deleted and refused; the version stays; the browser may try again', function (string $kind): void {
    $w = A::claimed();
    $id = (string) A::upload($w, (string) A::ads($w)[0]['id'])->json('data.id');
    $bytes = match ($kind) {
        'png' => ScriptFixtures::png(40, 30),
        'too_wide' => A::jpeg(641, 100),
        'too_small' => A::jpeg(15, 100),
        'cut_short' => substr(A::jpeg(100, 100), 0, 200),
        'text' => 'hello, I am not a picture',
        default => throw new RuntimeException("Unknown case {$kind}"),
    };
    A::thumbnail($w, $id, $bytes)->assertStatus(422)->assertJsonPath('errors.0.code', 'editing.thumbnail_invalid');
    $v = A::version($id);
    expect($v->thumb_status)->toBeNull()->and($v->thumb_object_key)->toBeNull()->and($v->status)->toBe('uploaded')
        ->and(A::store()->objects)->not->toHaveKey($v->object_key.'-thumb');
    A::thumbnail($w, $id, A::jpeg(640, 16))->assertOk();   // positive control: the edges of the limits pass
})->with(['png', 'too_wide', 'too_small', 'cut_short', 'text']);

it('(c) a thumbnail over 256 KiB is refused before anything is sent', function (): void {
    $w = A::claimed();
    $id = (string) A::upload($w, (string) A::ads($w)[0]['id'])->json('data.id');
    F::as($w['editor'])->postJson(F::url($w, "/versions/{$id}/thumbnail"), ['size' => AdThumbnail::MAX_BYTES + 1])->assertStatus(422)->assertJsonPath('errors.0.code', 'editing.thumbnail_invalid');
    F::as($w['editor'])->postJson(F::url($w, "/versions/{$id}/thumbnail"), ['size' => AdThumbnail::MAX_BYTES])->assertCreated();
});

it('(c) the byte check alone: the frame header decides, a fill byte and markers before it are read past', function (): void {
    $jpeg = A::jpeg(32, 48);
    expect(AdThumbnail::inspect($jpeg))->toBe(['width' => 32, 'height' => 48])
        ->and(AdThumbnail::inspect(substr($jpeg, 0, -2)))->toBeNull()
        ->and(AdThumbnail::inspect("\xFF\xD8\xFF\xD9"))->toBeNull()
        ->and(AdThumbnail::inspect(str_repeat('a', 300_000)))->toBeNull();
});

it('(d) the spec check: information only, matches / outside / unknown', function (): void {
    $spec = ['aspect_ratios' => ['9:16', '1:1'], 'min_seconds' => 15, 'max_seconds' => 30];
    expect(EditingAdReader::specCheck(1080, 1920, 20_000, $spec))->toBe(['format' => 'matches', 'length' => 'matches'])
        ->and(EditingAdReader::specCheck(1080, 1918, 20_000, $spec))->toBe(['format' => 'matches', 'length' => 'matches'])
        ->and(EditingAdReader::specCheck(1920, 1080, 31_000, $spec))->toBe(['format' => 'outside', 'length' => 'outside'])
        ->and(EditingAdReader::specCheck(1080, 1080, 14_999, $spec))->toBe(['format' => 'matches', 'length' => 'outside'])
        ->and(EditingAdReader::specCheck(null, null, null, $spec))->toBe(['format' => 'unknown', 'length' => 'unknown'])
        ->and(EditingAdReader::specCheck(1080, 1920, 20_000, ['aspect_ratios' => ['9:16'], 'min_seconds' => null, 'max_seconds' => null]))->toBe(['format' => 'matches', 'length' => 'unknown']);
});

it('(d) the upload page: each ad with its versions, the reported numbers checked against the wave spec, the limits and the thumbnail rule', function (): void {
    $w = A::claimed();
    WaveEditingSettings::query()->withoutGlobalScopes()->updateOrCreate(['wave_id' => $w['wave']->id], ['agency_id' => $w['agency']->id, 'aspect_ratios' => ['9:16'], 'min_seconds' => 15, 'max_seconds' => 30]);
    $ad = (string) A::ads($w)[0]['id'];
    A::upload($w, $ad, 'mp4', ['reported_width' => 1920, 'reported_height' => 1080, 'reported_duration_ms' => 20_000])->assertOk();
    $d = A::page($w)->assertOk()->json('data');
    expect($d['ads'][0]['versions'][0]['spec_check'])->toBe(['format' => 'outside', 'length' => 'matches'])
        ->and($d['ads'][0]['versions'][0]['uploaded_by']['id'])->toBe($w['editor']->ulid)
        ->and($d['limits']['thumbnail'])->toBe(['mime' => 'image/jpeg', 'max_bytes' => 262_144, 'min_side' => 16, 'max_side' => 640])
        ->and($d['counts']['uploaded'])->toBe(1)->and($d['counts']['total'])->toBe(count($d['ads']))
        ->and($d['can'])->toBe(['upload' => true, 'submit' => false, 'release' => false]);
    // the team reads the same page and may not upload
    $team = A::page($w, $w['staff'])->assertOk()->json('data');
    expect($team['ads'])->toBe($d['ads'])->and($team['can']['upload'])->toBeFalse();
});

it('(d) play and download links: short-lived, the download named from codes and ids and audited with ids only', function (): void {
    $w = A::claimed();
    $id = (string) A::upload($w, (string) A::ads($w)[0]['id'])->json('data.id');
    $play = F::as($w['editor'])->postJson(F::url($w, "/versions/{$id}/play"))->assertOk()->json('data');
    expect($play['expires_in'])->toBe(EditingAdReader::PLAY_MINUTES * 60)->and($play['url'])->toContain('cd=inline');
    expect(AuditLog::query()->where('action', 'editing.ad_downloaded')->count())->toBe(0);

    $dl = F::as($w['manager'])->postJson(F::url($w, "/versions/{$id}/download"))->assertOk()->json('data');
    expect($dl['expires_in'])->toBe(EditingAdReader::DOWNLOAD_MINUTES * 60)
        ->and(rawurldecode($dl['url']))->toContain('attachment; filename="S1-ad-a-v1-'.strtolower($id).'.mp4"')
        ->and(rawurldecode($dl['url']))->not->toContain('Creator Name');
    $row = AuditLog::query()->where('action', 'editing.ad_downloaded')->sole();
    expect(array_keys(F::meta($row)))->toBe(['job_id', 'ad_id', 'ad_version_id', 'version_number'])->and($row->actor_id)->toBe($w['manager']->id)
        ->and(json_encode($row->getAttributes()))->not->toContain(FakeFootageStorage::CANARY)
        ->and(json_encode($row->getAttributes()))->not->toContain('.mp4');
});

it('(d) no link to a version that is not finished, or to a thumbnail that is not there', function (): void {
    $w = A::claimed();
    $up = (string) A::start($w, (string) A::ads($w)[0]['id'], 5000)->json('data.upload');
    F::as($w['editor'])->postJson(F::url($w, "/versions/{$up}/play"))->assertNotFound();
    $id = (string) A::upload($w, (string) A::ads($w)[1]['id'])->json('data.id');
    F::as($w['editor'])->postJson(F::url($w, "/versions/{$id}/thumbnail/link"))->assertNotFound();
    F::as($w['editor'])->postJson(F::url($w, "/versions/{$id}/play"))->assertOk();
});

it('(f) deliverables: grouped by creator, counts per state, never ready in PL-7.2, with the honest count', function (): void {
    $w = A::claimed();
    $before = A::deliverables($w, $w['admin'])->assertOk()->json('data');
    $n = count(A::ads($w));
    expect($before['counts']['empty'])->toBe($n)->and($before['ready_for_client'])->toBeFalse()->and($before['not_ready_reason'])->toBe('not_all_approved');
    A::uploadAll($w);
    A::submit($w)->assertOk();
    $d = A::deliverables($w, $w['admin'])->assertOk()->json('data');
    expect($d['read_only'])->toBeFalse()->and($d['creators'])->toHaveCount(1)
        ->and($d['creators'][0]['jobs'][0]['id'])->toBe($w['job']->ulid)
        ->and($d['creators'][0]['jobs'][0]['ads'])->toHaveCount($n)
        ->and($d['counts'])->toMatchArray(['total' => $n, 'in_review' => $n, 'approved' => 0, 'jobs' => 1, 'jobs_in_review' => 1])
        ->and($d['ready_for_client'])->toBeFalse()->and($d['not_ready_reason'])->toBe('not_all_approved')
        ->and($d['approved_of_total'])->toBe(['approved' => 0, 'total' => $n]);
    // what it would take: every ad approved (PL-7.3 does it; set by hand here, the positive control of the flag)
    EditingAd::query()->withoutGlobalScopes()->update(['state' => EditingAd::APPROVED]);
    $ready = A::deliverables($w, $w['admin'])->assertOk()->json('data');
    expect($ready['ready_for_client'])->toBeTrue()->and($ready['not_ready_reason'])->toBeNull();
});

it('(f) deliverables of a wave with no job: no ads, not ready, reason no_ads', function (): void {
    $w = F::sent();
    $d = A::deliverables($w, $w['admin'])->assertOk()->json('data');
    expect($d['creators'])->toBe([])->and($d['ready_for_client'])->toBeFalse()->and($d['not_ready_reason'])->toBe('no_ads')->and($d['counts']['jobs'])->toBe(0);
});

it('(f) deliverables: an editor reads them read-only for a wave where they hold a job; another editor gets 404; manager and staff see all', function (): void {
    $w = A::claimed();
    A::deliverables($w, $w['editor'])->assertOk()->assertJsonPath('data.read_only', true);
    A::deliverables($w, $w['editor2'])->assertNotFound();
    A::deliverables($w, $w['manager'])->assertOk()->assertJsonPath('data.read_only', false);
    A::deliverables($w, $w['staff'])->assertOk()->assertJsonPath('data.read_only', false);
});

/**
 * A second job in the same wave for ANOTHER creator, held by `editor2` (walk fix B3). Its creator's name is one no other row holds.
 *
 * @param  array<string, mixed>  $w
 */
function pl72OtherCreatorJob(array $w, string $creatorName): EditingJob
{
    $creator = Creator::factory()->create(['display_name' => $creatorName]);
    $script = WaveScript::query()->withoutGlobalScopes()->whereKey($w['job']->script_id)->firstOrFail();
    $copy = $script->replicate();
    $copy->forceFill(['ulid' => (string) Str::ulid(), 'number' => (int) WaveScript::query()->withoutGlobalScopes()->max('number') + 1])->save();
    $job = $w['job']->replicate();
    $job->forceFill(['ulid' => (string) Str::ulid(), 'script_id' => $copy->id, 'creator_id' => $creator->id, 'editor_user_id' => $w['editor2']->id, 'state' => EditingJob::EDITING, 'revision' => 0])->save();

    return $job;
}

it('walk fix B3: an editor’s deliverables hold ONLY their own jobs; the wave’s totals stay; the agency sees every job (control)', function (): void {
    $w = A::claimed();
    A::uploadAll($w);
    $n = count(A::ads($w));
    // An editor with no job in the wave gets nothing of it (before the second job exists).
    A::deliverables($w, $w['editor2'])->assertNotFound();

    $other = pl72OtherCreatorJob($w, 'Zora Unseen-Creator');
    $otherEditor = (string) $w['editor2']->name;

    // The editor: exactly their own job, nothing of the other one.
    $mine = A::deliverables($w, $w['editor'])->assertOk();
    $d = $mine->json('data');
    $ids = [];
    foreach ($d['creators'] as $group) {
        foreach ($group['jobs'] as $job) {
            $ids[] = $job['id'];
        }
    }
    expect($ids)->toBe([$w['job']->ulid])
        ->and($d['creators'])->toHaveCount(1);
    $raw = (string) $mine->getContent();
    expect($raw)->not->toContain('Zora Unseen-Creator');
    expect($raw)->not->toContain($other->ulid);
    expect($raw)->not->toContain($otherEditor);
    // The "This wave" card keeps the wave's numbers: both jobs, every ad of both.
    expect($d['counts']['jobs'])->toBe(2)
        ->and($d['counts']['creators'])->toBe(2)
        ->and($d['counts']['total'])->toBe(2 * $n)
        ->and($d['counts']['uploaded'] + $d['counts']['in_review'])->toBe($n)
        ->and($d['counts']['empty'])->toBe($n);

    // The other editor: their own job only (and so now 200).
    $theirs = A::deliverables($w, $w['editor2'])->assertOk();
    expect(array_column(array_merge(...array_column($theirs->json('data.creators'), 'jobs')), 'id'))->toBe([$other->ulid]);
    expect((string) $theirs->getContent())->not->toContain($w['job']->ulid);

    // Positive control: the agency's answer holds both jobs, the other creator's and the other editor's names.
    $team = A::deliverables($w, $w['manager'])->assertOk();
    $teamIds = array_column(array_merge(...array_column($team->json('data.creators'), 'jobs')), 'id');
    expect($teamIds)->toContain($w['job']->ulid)->toContain($other->ulid)
        ->and((string) $team->getContent())->toContain('Zora Unseen-Creator')
        ->and((string) $team->getContent())->toContain($otherEditor)
        ->and($team->json('data.counts.jobs'))->toBe(2);
});

it('(f) the wave Editing page rows carry the ad counts of each job', function (): void {
    $w = A::claimed();
    A::upload($w, (string) A::ads($w)[0]['id'])->assertOk();
    $r = F::as($w['manager'])->getJson(F::url($w, "/jobs?scope=all&wave={$w['wave']->ulid}"))->assertOk()->assertJsonCount(1, 'data');
    expect($r->json('data.0.id'))->toBe($w['job']->ulid)->and($r->json('data.0.ads.uploaded'))->toBe(1)->and($r->json('data.0.ads.total'))->toBe(count(A::ads($w)));
});

it('(f) deliverables are READ ONLY: before any ad row exists they show the slots as empty with no id, and write nothing', function (): void {
    $w = A::claimed();
    $writes = [];
    DB::listen(static function ($q) use (&$writes): void {
        if (preg_match('/^\s*(insert|update|delete)/i', $q->sql) === 1) {
            $writes[] = $q->sql;
        }
    });
    $d = A::deliverables($w, $w['admin'])->assertOk()->json('data');
    $ads = $d['creators'][0]['jobs'][0]['ads'];
    expect($writes)->toBe([])->and(EditingAd::query()->withoutGlobalScopes()->count())->toBe(0)
        ->and(count($ads))->toBeGreaterThan(1)->and(array_unique(array_column($ads, 'id')))->toBe([null])->and(array_unique(array_column($ads, 'state')))->toBe(['empty']);
});
