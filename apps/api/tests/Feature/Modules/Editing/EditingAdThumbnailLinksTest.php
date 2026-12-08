<?php

declare(strict_types=1);

use App\Modules\Editing\Models\EditingAd;
use App\Modules\Editing\Models\EditingJob;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Strategy\Models\WaveScriptVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\Pl71Fixtures as F;
use Tests\Support\Pl72Fixtures as A;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-7.2 Stage 2: the read answers carry each thumbnail's short inline link (one call per tile would meet the 30-a-minute link limit),
 * only where the reader may open the version; and the upload page lists the job's retired ads plainly, never counted.
 */

/**
 * Upload V1 of the first ad, with a thumbnail. Returns the version id.
 *
 * @param  array<string, mixed>  $w
 */
function pl72ThumbOn(array $w): string
{
    $id = (string) A::upload($w, (string) A::ads($w)[0]['id'])->assertOk()->json('data.id');
    A::thumbnail($w, $id, A::jpeg())->assertOk();

    return $id;
}

/**
 * One job of a deliverables answer, by its id.
 *
 * @return array<string, mixed>
 */
function pl72Job(mixed $jobs, string $id): array
{
    foreach (is_array($jobs) ? $jobs : [] as $job) {
        if (is_array($job) && ($job['id'] ?? null) === $id) {
            return $job;
        }
    }
    throw new RuntimeException("job {$id} is not in the answer");
}

/**
 * A second job in the same wave (another script of the same brief), held by `editor2`.
 *
 * @param  array<string, mixed>  $w
 */
function pl72SecondJob(array $w): EditingJob
{
    $script = WaveScript::query()->withoutGlobalScopes()->whereKey($w['job']->script_id)->firstOrFail();
    $copy = $script->replicate();
    $copy->forceFill(['ulid' => (string) Str::ulid(), 'number' => (int) WaveScript::query()->withoutGlobalScopes()->max('number') + 1])->save();
    $job = $w['job']->replicate();
    $job->forceFill(['ulid' => (string) Str::ulid(), 'script_id' => $copy->id, 'editor_user_id' => $w['editor2']->id, 'state' => EditingJob::EDITING, 'revision' => 0])->save();

    return $job;
}

it('the upload page gives a version with a ready thumbnail its link; a version without one has none', function (): void {
    $w = A::claimed();
    $with = pl72ThumbOn($w);
    $without = (string) A::upload($w, (string) A::ads($w)[1]['id'])->assertOk()->json('data.id');
    $ads = A::page($w)->assertOk()->json('data.ads');
    expect($ads[0]['versions'][0]['id'])->toBe($with)->and($ads[0]['versions'][0]['thumbnail_url'])->toBeString()->toContain('-thumb')
        ->and($ads[1]['versions'][0]['id'])->toBe($without)->and($ads[1]['versions'][0]['thumbnail_url'])->toBeNull();
    // The team reads the same page with the same link (positive control for the agency side).
    expect(A::page($w, $w['staff'])->assertOk()->json('data.ads.0.versions.0.thumbnail_url'))->toBeString();
});

it('a thumbnail whose upload never finished gives no link', function (): void {
    $w = A::claimed();
    $id = (string) A::upload($w, (string) A::ads($w)[0]['id'])->assertOk()->json('data.id');
    F::as($w['editor'])->postJson(F::url($w, "/versions/{$id}/thumbnail"), ['size' => 1000])->assertCreated();
    expect(A::page($w)->assertOk()->json('data.ads.0.versions.0.thumbnail_url'))->toBeNull();
});

it('the job rows carry the first thumbnail of the job for its editor and the team; a pool preview by another editor carries none', function (): void {
    $w = A::claimed();
    pl72ThumbOn($w);
    expect(F::as($w['editor'])->getJson(F::url($w, '/jobs?scope=mine'))->assertOk()->json('data.0.thumbnail_url'))->toBeString()
        ->and(F::as($w['manager'])->getJson(F::url($w, '/jobs?scope=all'))->assertOk()->json('data.0.thumbnail_url'))->toBeString();
    // The manager gives the job back to the pool: the cut stays, and another editor previews the job.
    F::as($w['manager'])->postJson(F::jobUrl($w, $w['job'], '/unassign'), ['revision' => F::fresh($w['job'])->revision])->assertOk();
    $pool = F::as($w['editor2'])->getJson(F::url($w, '/jobs?scope=pool'))->assertOk()->json('data');
    expect($pool)->toHaveCount(1)->and($pool[0]['id'])->toBe($w['job']->ulid)->and($pool[0]['thumbnail_url'])->toBeNull();
    expect(F::as($w['manager'])->getJson(F::url($w, '/jobs?scope=all'))->assertOk()->json('data.0.thumbnail_url'))->toBeString();
});

it('deliverables: the team and the job\'s own editor get the link; another editor of the same wave does not get that job at all (B3)', function (): void {
    $w = A::claimed();
    pl72ThumbOn($w);
    $second = pl72SecondJob($w);

    $mine = A::deliverables($w, $w['editor'])->assertOk()->json('data.creators.0.jobs');
    $first = pl72Job($mine, $w['job']->ulid);
    expect($first['can_open'])->toBeTrue()->and($first['ads'][0]['current_version']['thumbnail_url'])->toBeString();

    // Walk fix B3 (Pedram's ruling 2026-12-08): the other editor's answer holds only their own job, so no link to this one either.
    $theirs = A::deliverables($w, $w['editor2'])->assertOk();
    $own = pl72Job($theirs->json('data.creators.0.jobs'), $second->ulid);
    expect($own['can_open'])->toBeTrue()
        ->and($theirs->json('data.creators.0.jobs'))->toHaveCount(1);
    expect((string) $theirs->getContent())->not->toContain($w['job']->ulid);

    $team = pl72Job(A::deliverables($w, $w['staff'])->assertOk()->json('data.creators.0.jobs'), $w['job']->ulid);
    expect($team['can_open'])->toBeTrue()->and($team['ads'][0]['current_version']['thumbnail_url'])->toBeString();
});

it('the upload page lists a retired ad plainly with its versions; it is not counted and does not hold submit back', function (): void {
    $w = A::claimed();
    $ads = A::ads($w);
    $gone = (string) $ads[0]['id'];
    A::upload($w, $gone)->assertOk();
    // The first hook leaves the brief's version (what "Send update" does).
    $v = WaveScriptVersion::query()->withoutGlobalScopes()->whereKey(F::fresh($w['job'])->script_version_id)->firstOrFail();
    $content = (array) $v->content;
    $content['hooks'] = array_values(array_slice((array) $content['hooks'], 1));
    $next = $v->replicate();
    $next->forceFill(['ulid' => (string) Str::ulid(), 'content' => $content, 'number' => (int) $v->number + 1])->save();
    EditingJob::query()->withoutGlobalScopes()->whereKey($w['job']->id)->update(['script_version_id' => $next->id]);

    $page = A::page($w)->assertOk()->json('data');
    expect(array_column($page['ads'], 'id'))->not->toContain($gone)
        ->and($page['retired_ads'])->toHaveCount(1)->and($page['retired_ads'][0]['id'])->toBe($gone)
        ->and($page['retired_ads'][0]['retired_at'])->toBeString()->and($page['retired_ads'][0]['versions'])->toHaveCount(1)
        ->and($page['counts']['total'])->toBe(count($ads) - 1)->and(A::ad($gone)->state)->toBe(EditingAd::RETIRED);

    foreach ($page['ads'] as $ad) {
        A::upload($w, (string) $ad['id'])->assertOk();
    }
    A::submit($w)->assertOk()->assertJsonPath('data.job.state', 'in_review')->assertJsonCount(1, 'data.retired_ads');
});

it('a job with no retired ad answers an empty list (positive control for the key)', function (): void {
    $w = A::claimed();
    expect(A::page($w)->assertOk()->json('data.retired_ads'))->toBe([]);
});
