<?php

declare(strict_types=1);

namespace App\Modules\Editing\Services;

use App\Modules\Editing\Models\EditingAd;
use App\Modules\Editing\Models\EditingAdVersion;
use App\Modules\Editing\Models\EditingJob;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Models\WaveScriptVersion;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * PL-7.2 (plan §1.2, §1.4): the ad slots of a job, one per hook of the job's FROZEN script version (`editing_jobs.script_version_id`).
 *
 *  - Made lazily, on the first read of the job's ads, and exactly once: {@see self::ensure()} first compares without a lock (nothing to do:
 *    no write, no lock); otherwise it locks the job and {@see self::sync()} compares again under the lock. Two simultaneous first reads
 *    run one after the other on the job lock; the second finds the rows and writes nothing. The unique `(job_id, hook_key)` is the backstop.
 *  - When the job's version changes (Send update under an editor, PL-7.1 {@see EditingJobs::follow()}), the next sync makes the new hooks'
 *    ads (`empty`), RETIRES the ads of hooks that are gone (versions kept, hidden; an upload still being SENT to it is aborted, one being
 *    FINISHED is kept by the finishing step), and marks an ad whose hook's words changed `changed_since_upload` when it holds a version (an
 *    `approved` one goes back to `uploaded`, as the footage rule). A hook that comes back un-retires its ad with its versions. Nothing is
 *    ever deleted.
 *
 * Every write here runs with the job row locked by the caller (lock order: wave, card, job, ad, version).
 */
final class EditingAds
{
    /**
     * The hooks of the job's frozen script version, in order.
     *
     * @return list<array{key: string, position: int, code: string|null, hash: string}>
     */
    public static function wanted(EditingJob $job): array
    {
        return self::hooksOf(WaveScriptVersion::query()->withoutGlobalScopes()->whereKey($job->script_version_id)->value('content'));
    }

    /**
     * The hash of one hook of a script version's content (its shot, its visual and its texts): an ad's and a version's `spec_hash`.
     * PL-8 R.5.13 reads it too, to find the script version a sent video was made from.
     *
     * @param  array<mixed>  $hook
     */
    public static function hookHash(array $hook): string
    {
        return sha1((string) json_encode([$hook['shot_type'] ?? null, $hook['visual_description'] ?? null, $hook['texts'] ?? []], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** Is a write needed to bring the job's ads in line with its version? Read only, no lock. */
    public static function outOfLine(EditingJob $job): bool
    {
        $wanted = self::wanted($job);
        $ads = EditingAd::query()->withoutGlobalScopes()->where('job_id', $job->id)->get(['hook_key', 'position', 'code', 'spec_hash', 'state'])->keyBy('hook_key');
        $keys = [];
        foreach ($wanted as $w) {
            $keys[$w['key']] = true;
            $ad = $ads->get($w['key']);
            if ($ad === null || $ad->state === EditingAd::RETIRED || $ad->spec_hash !== $w['hash'] || $ad->position !== $w['position'] || $ad->code !== $w['code']) {
                return true;
            }
        }
        foreach ($ads as $key => $ad) {
            if (! isset($keys[(string) $key]) && $ad->state !== EditingAd::RETIRED) {
                return true;
            }
        }

        return false;
    }

    /** Bring the job's ads in line, locking the job only when something is to be written. Returns the job as it is now. */
    public static function ensure(EditingJob $job): EditingJob
    {
        if (! self::outOfLine($job)) {
            return $job;
        }

        return DB::transaction(static function () use ($job): EditingJob {
            $locked = EditingJob::query()->withoutGlobalScopes()->whereKey($job->id)->lockForUpdate()->firstOrFail();
            self::sync($locked);

            return $locked;
        });
    }

    /**
     * Under the job lock (held by the caller): make, un-retire, retire and mark. Writes nothing when everything is in line.
     *
     * @return array{added: int, retired: int, changed: int, revived: int}
     */
    public static function sync(EditingJob $lockedJob, ?User $actor = null): array
    {
        if (DB::transactionLevel() < 1) {
            throw new \LogicException('The ads of a job are synced with the job locked.');
        }
        $out = ['added' => 0, 'retired' => 0, 'changed' => 0, 'revived' => 0];
        $wanted = self::wanted($lockedJob);
        $ads = EditingAd::query()->withoutGlobalScopes()->where('job_id', $lockedJob->id)->orderBy('id')->lockForUpdate()->get()->keyBy('hook_key');
        $keep = [];
        $now = Carbon::now();
        // PL-7.3: a job past editing (in review, changes requested, approved). An ad that holds a version and must be looked at again
        // (its hook changed, or it came back) waits for the AGENCY (`in_review`), not for the editor; a new hook's ad is `empty`, and
        // EditingRounds::settle() below then opens a round so the editor makes it (tech-debt 150).
        $pastEditing = in_array($lockedJob->state, EditingJobs::CUT_STATES, true);
        $again = $pastEditing ? EditingAd::IN_REVIEW : EditingAd::UPLOADED;

        foreach ($wanted as $w) {
            $keep[$w['key']] = true;
            $ad = $ads->get($w['key']);
            if ($ad === null) {
                try {
                    DB::transaction(static fn () => EditingAd::query()->create([
                        'agency_id' => $lockedJob->agency_id, 'job_id' => $lockedJob->id, 'hook_key' => $w['key'], 'position' => $w['position'],
                        'code' => $w['code'], 'spec_hash' => $w['hash'], 'state' => EditingAd::EMPTY,
                    ]));
                    $out['added']++;
                } catch (UniqueConstraintViolationException) {
                    // made by another transaction: the job lock makes this unreachable; the key is the backstop, never a 500
                }

                continue;
            }
            if ($ad->state === EditingAd::RETIRED) {
                $ad->state = $ad->current_version_id === null ? EditingAd::EMPTY : $again;
                $ad->retired_at = null;
                $out['revived']++;
            }
            if ($ad->spec_hash !== $w['hash']) {
                if ($ad->current_version_id !== null) {
                    $ad->changed_since_upload = true;
                    if ($ad->state === EditingAd::APPROVED) {
                        $ad->state = $again;   // "an approved ad on a changed hook needs the agency's eye again" (plan §1.4)
                    }
                    $out['changed']++;
                }
                $ad->spec_hash = $w['hash'];
            }
            $ad->position = $w['position'];
            $ad->code = $w['code'];
            if ($ad->isDirty()) {
                $ad->save();
            }
        }

        $abort = [];
        foreach ($ads as $key => $ad) {
            if (isset($keep[(string) $key]) || $ad->state === EditingAd::RETIRED) {
                continue;
            }
            $ad->state = EditingAd::RETIRED;
            $ad->retired_at = $now;
            $ad->save();
            $out['retired']++;
            // An upload still being SENT to a retired ad is aborted (the editor cannot see it any more). One being FINISHED
            // (`completing`) is left alone: its finishing step keeps the file as a version of the retired ad.
            $open = EditingAdVersion::query()->withoutGlobalScopes()->where('ad_id', $ad->id)->where('status', EditingAdVersion::UPLOADING)->lockForUpdate()->get();
            foreach ($open as $v) {
                $v->forceFill(['status' => EditingAdVersion::ABORTED, 'purge_after' => $now])->save();
                $abort[] = $v->id;
            }
        }
        if ($abort !== []) {
            DB::afterCommit(static function () use ($abort): void {
                foreach ($abort as $id) {
                    $v = EditingAdVersion::query()->withoutGlobalScopes()->whereKey($id)->first();
                    if ($v !== null) {
                        app(EditingAdUploads::class)->purge($v);
                    }
                }
            });
        }
        if ($pastEditing && array_sum($out) > 0) {
            EditingRounds::settle($lockedJob, $actor);
        }

        return $out;
    }

    /**
     * READ ONLY: the ads of each job AS THEY WILL BE after a sync, without writing (a GET under the waves routes never writes). A hook with
     * no ad row yet is an `empty` ad with no id. Retired ads are left out. Two queries whatever the number of jobs (PL-8X: the ads, and
     * every job's script version in one read).
     *
     * @param  Collection<int, EditingJob>  $jobs
     * @return array<int, list<array{ad: EditingAd|null, key: string, position: int, code: string|null, state: string}>> by job id
     */
    public static function view(Collection $jobs): array
    {
        if ($jobs->isEmpty()) {
            return [];
        }
        $ads = EditingAd::query()->withoutGlobalScopes()->whereIn('job_id', $jobs->pluck('id')->all())->orderBy('id')->get()->groupBy('job_id');
        $versions = WaveScriptVersion::query()->withoutGlobalScopes()->whereIn('id', $jobs->pluck('script_version_id')->unique()->all())->get(['id', 'content'])->keyBy('id');
        $out = [];
        foreach ($jobs as $job) {
            $mine = ($ads->get($job->id) ?? collect())->keyBy('hook_key');
            $rows = [];
            foreach (self::hooksOf($versions->get($job->script_version_id)?->content) as $w) {
                /** @var EditingAd|null $ad */
                $ad = $mine->get($w['key']);
                $state = $ad === null ? EditingAd::EMPTY : ($ad->state === EditingAd::RETIRED ? self::stateFromVersion($ad) : $ad->state);
                $rows[] = ['ad' => $ad, 'key' => $w['key'], 'position' => $w['position'], 'code' => $w['code'], 'state' => $state];
            }
            $out[$job->id] = $rows;
        }

        return $out;
    }

    /**
     * Counts per state of the ads of one job (from {@see self::view()}).
     *
     * @param  list<array{state: string}>  $rows
     * @return array{total: int, empty: int, uploaded: int, in_review: int, changes_requested: int, approved: int}
     */
    public static function counts(array $rows): array
    {
        $c = ['total' => count($rows), 'empty' => 0, 'uploaded' => 0, 'in_review' => 0, 'changes_requested' => 0, 'approved' => 0];
        foreach ($rows as $r) {
            if (isset($c[$r['state']]) && $r['state'] !== 'total') {
                $c[$r['state']]++;
            }
        }

        return $c;
    }

    /** A cut of this job exists: an uploaded ad version (whoever uploaded it, whoever is on the job now). */
    public static function hasCut(int $jobId): bool
    {
        return EditingAdVersion::query()->withoutGlobalScopes()->where('job_id', $jobId)->where('status', EditingAdVersion::UPLOADED)->exists();
    }

    /**
     * The hooks of one script version's content, in order ({@see wanted()} and {@see view()}, which reads every version at once).
     *
     * @return list<array{key: string, position: int, code: string|null, hash: string}>
     */
    private static function hooksOf(mixed $content): array
    {
        $content = (array) ($content ?? []);
        if (is_string($content[0] ?? null)) {
            $content = (array) json_decode((string) $content[0], true);
        }
        $out = [];
        foreach ((array) ($content['hooks'] ?? []) as $i => $h) {
            if (! is_array($h) || ! isset($h['ref'])) {
                continue;
            }
            $out[] = [
                'key' => mb_substr((string) $h['ref'], 0, 40),
                'position' => (int) ($h['position'] ?? ($i + 1)),
                'code' => isset($h['letter']) ? mb_substr((string) $h['letter'], 0, 8) : null,
                'hash' => self::hookHash($h),
            ];
        }
        usort($out, static fn (array $a, array $b): int => $a['position'] <=> $b['position']);

        return $out;
    }

    /** The state an ad returns to when its hook comes back: what its current version says (an ad's review state is not kept while retired). */
    private static function stateFromVersion(EditingAd $ad): string
    {
        return $ad->current_version_id === null ? EditingAd::EMPTY : EditingAd::UPLOADED;
    }
}
