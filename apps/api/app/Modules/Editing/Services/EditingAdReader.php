<?php

declare(strict_types=1);

namespace App\Modules\Editing\Services;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Facades\Audit;
use App\Modules\Brands\Models\Brand;
use App\Modules\Creators\Models\Creator;
use App\Modules\Editing\Features\ClientAdReviewEnabled;
use App\Modules\Editing\Models\EditingAd;
use App\Modules\Editing\Models\EditingAdVersion;
use App\Modules\Editing\Models\EditingJob;
use App\Modules\Editing\Progress\WaveAdsApproved;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Footage\FootageLimits;
use App\Modules\Strategy\Footage\FootageStorage;
use App\Modules\Strategy\Footage\FootageStorageFailed;
use App\Modules\Strategy\Models\HandoffBrief;
use App\Modules\Strategy\Models\WaveCreator;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Waves\Models\Wave;
use App\Modules\Waves\Models\WaveMarket;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * PL-7.2: what is read about final ads, the submit of a job, and the wave's deliverables.
 *
 *  - The upload page (`GET jobs/{job}/ads`): the job's editor and the team (admin, manager, staff). Makes the ad slots on the first read
 *    ({@see EditingAds::ensure()}). Each ad with its versions (newest first), the current one, the open upload, and the numbers the
 *    editor's browser reported against the wave's spec as plain information: `matches`, `outside` or `unknown`. Never used for a decision.
 *  - Links, fetched at that moment and never stored: play (15 minutes, inline), download (5 minutes, attachment, named from codes and
 *    ids, audited), the thumbnail (15 minutes, inline JPEG).
 *  - Submit (per JOB): every ad of the job holds an uploaded version and no upload of the job is open. The job and its ads go `in_review`;
 *    the editor cannot upload or give the job back after that. Nothing moves it further in PL-7.2 (the agency's review is PL-7.3).
 *  - Deliverables (`GET waves/{wave}/deliverables`, READ ONLY: a GET under the waves routes never writes): grouped by creator, a tile per
 *    ad. "Ready for the client" only when every ad is approved, which PL-7.2 cannot reach: the honest count says so. The team sees every
 *    wave of the agency; an editor only a wave where they hold a job, read only.
 */
final class EditingAdReader
{
    public const int PLAY_MINUTES = FootageLimits::PLAY_URL_MINUTES;

    public const int DOWNLOAD_MINUTES = FootageLimits::DOWNLOAD_URL_MINUTES;

    /** Ratios match when they differ by less than this (a 1080 x 1920 file is 9:16; a 1080 x 1918 one still is). */
    private const float RATIO_TOLERANCE = 0.01;

    public function __construct(private readonly FootageStorage $storage) {}

    /**
     * @return array<string, mixed>
     *
     * @throws EditingRefused
     */
    public function page(Agency $agency, User $user, string $jobUlid): array
    {
        $job = (new EditingAssignments)->find($agency, $jobUlid);
        if (! EditingAccess::worksOn($user, $job)) {
            throw EditingRefused::notFound();
        }
        $job = EditingAds::ensure($job);
        $wave = Wave::query()->withoutGlobalScopes()->whereKey($job->wave_id)->firstOrFail();
        $spec = WaveEditingSpec::present($wave);
        $ads = EditingAd::query()->withoutGlobalScopes()->where('job_id', $job->id)->where('state', '!=', EditingAd::RETIRED)->orderBy('position')->orderBy('id')->get();
        $versions = EditingAdVersion::query()->withoutGlobalScopes()->whereIn('ad_id', $ads->pluck('id')->all())
            ->whereIn('status', [EditingAdVersion::UPLOADED, EditingAdVersion::UPLOADING, EditingAdVersion::COMPLETING])->orderByDesc('number')->orderByDesc('id')->get()->groupBy('ad_id');
        // Stage 2: the job's retired ads (their hook left the script), shown plainly with their versions kept; never counted, never submitted.
        $retiredAds = EditingAd::query()->withoutGlobalScopes()->where('job_id', $job->id)->where('state', EditingAd::RETIRED)->orderBy('position')->orderBy('id')->get();
        $retiredVersions = EditingAdVersion::query()->withoutGlobalScopes()->whereIn('ad_id', $retiredAds->pluck('id')->all())
            ->where('status', EditingAdVersion::UPLOADED)->orderByDesc('number')->orderByDesc('id')->get()->groupBy('ad_id');
        $users = User::query()->whereIn('id', $versions->flatten()->merge($retiredVersions->flatten())->pluck('uploaded_by_user_id')->filter()->unique()->all())->get(['id', 'ulid', 'name'])->keyBy('id');
        $thumbs = AdThumbnailLinks::forVersions(array_values(array_map('intval', $versions->flatten()->merge($retiredVersions->flatten())
            ->where('status', EditingAdVersion::UPLOADED)->pluck('id')->all())));

        $out = [];
        $openAny = false;
        $missing = 0;
        foreach ($ads as $ad) {
            /** @var Collection<int, EditingAdVersion> $mine */
            $mine = $versions->get($ad->id) ?? collect();
            $open = $mine->first(static fn (EditingAdVersion $v): bool => in_array($v->status, EditingAdVersion::OPEN, true));
            $openAny = $openAny || $open !== null;
            $missing += $ad->current_version_id === null ? 1 : 0;
            $current = $ad->current_version_id === null ? null : $mine->firstWhere('id', $ad->current_version_id);
            $out[] = [
                'id' => $ad->ulid,
                'position' => $ad->position,
                'code' => $ad->code,
                'state' => $ad->state,
                'changed_since_upload' => $ad->changed_since_upload,
                'current_version' => $current?->ulid,
                'versions' => array_values($mine->where('status', EditingAdVersion::UPLOADED)->map(fn (EditingAdVersion $v): array => $this->presentVersion($v, $spec, $users, $thumbs))->all()),
                'open_upload' => $open === null ? null : [
                    'id' => $open->ulid, 'status' => $open->status, 'bytes' => $open->declared_bytes, 'started_at' => $open->started_at->toIso8601String(),
                    'mine' => $open->uploaded_by_user_id === $user->id,
                ],
            ];
        }
        $mayUpload = EditingAccess::isEditor($user) && $job->editor_user_id === $user->id && in_array($job->state, [EditingJob::EDITING, EditingJob::CHANGES_REQUESTED], true) && $job->script_removed_at === null;

        return [
            'job' => ['id' => $job->ulid, 'state' => $job->state, 'revision' => $job->revision, 'script_changed_at' => $job->script_changed_at?->toIso8601String()],
            'spec' => $spec,
            'ads' => $out,
            'retired_ads' => array_values($retiredAds->map(fn (EditingAd $ad): array => [
                'id' => $ad->ulid, 'position' => $ad->position, 'code' => $ad->code, 'retired_at' => $ad->retired_at?->toIso8601String(),
                'versions' => array_values(($retiredVersions->get($ad->id) ?? collect())->map(fn (EditingAdVersion $v): array => $this->presentVersion($v, $spec, $users, $thumbs))->all()),
            ])->all()),
            'counts' => EditingAds::counts(array_map(static fn (array $a): array => ['state' => $a['state']], $out)),
            'limits' => ['max_bytes' => FootageLimits::MAX_BYTES, 'part_bytes' => FootageLimits::PART_BYTES, 'containers' => [FootageLimits::MP4, FootageLimits::MOV],
                'thumbnail' => ['mime' => AdThumbnail::MIME, 'max_bytes' => AdThumbnail::MAX_BYTES, 'min_side' => AdThumbnail::MIN_SIDE, 'max_side' => AdThumbnail::MAX_SIDE]],
            'can' => [
                'upload' => $mayUpload,
                'submit' => $mayUpload && $job->state === EditingJob::EDITING && $out !== [] && $missing === 0 && ! $openAny,
                'release' => $job->editor_user_id !== null && (EditingAccess::canManage($user) || ($job->editor_user_id === $user->id && ! EditingJobs::cutExists($job))),
            ],
        ];
    }

    /**
     * A link to one uploaded version: `play` (inline, 15 minutes), `download` (attachment, 5 minutes, audited) or `thumbnail` (the JPEG).
     *
     * @return array{url: string, expires_in: int}
     *
     * @throws EditingRefused
     */
    public function link(Agency $agency, User $user, string $versionUlid, string $mode): array
    {
        $v = EditingAdVersion::query()->withoutGlobalScopes()->where('agency_id', $agency->id)->where('ulid', $versionUlid)
            ->where('status', EditingAdVersion::UPLOADED)->whereNull('object_deleted_at')->first() ?? throw EditingRefused::notFound();
        $job = EditingJob::query()->withoutGlobalScopes()->whereKey($v->job_id)->firstOrFail();
        if (! EditingAccess::worksOn($user, $job)) {
            throw EditingRefused::notFound();
        }
        try {
            if ($mode === 'thumbnail') {
                if ($v->thumb_status !== EditingAdVersion::THUMB_READY || $v->thumb_object_key === null) {
                    throw EditingRefused::notFound();
                }

                return ['url' => $this->storage->presignGet($v->thumb_object_key, AdThumbnail::LINK_MINUTES, 'inline', AdThumbnail::MIME), 'expires_in' => AdThumbnail::LINK_MINUTES * 60];
            }
            if ($mode === 'play') {
                return ['url' => $this->storage->presignGet($v->object_key, self::PLAY_MINUTES, 'inline', FootageLimits::mimeOf($v->container)), 'expires_in' => self::PLAY_MINUTES * 60];
            }
            $ad = EditingAd::query()->withoutGlobalScopes()->whereKey($v->ad_id)->firstOrFail();
            $name = sprintf('S%d-ad-%s-v%d-%s.%s', (int) WaveScript::query()->withoutGlobalScopes()->whereKey($job->script_id)->value('number'),
                strtolower(preg_replace('/[^A-Za-z0-9]/', '', (string) ($ad->code ?? $ad->position)) ?: (string) $ad->position), (int) $v->number, strtolower($v->ulid), $v->container ?? 'mp4');
            $url = $this->storage->presignGet($v->object_key, self::DOWNLOAD_MINUTES, 'attachment; filename="'.$name.'"', 'application/octet-stream');
        } catch (FootageStorageFailed) {
            throw new EditingRefused(EditingRefused::STORAGE_UNAVAILABLE, 'The link could not be made right now. Try again in a moment.', 502);
        }
        Audit::log(action: AuditAction::EditingAdDownloaded, actor: $user, subject: $v, metadata: ['job_id' => $job->id, 'ad_id' => $v->ad_id, 'ad_version_id' => $v->id, 'version_number' => $v->number], agencyId: $job->agency_id);

        return ['url' => $url, 'expires_in' => self::DOWNLOAD_MINUTES * 60];
    }

    /**
     * Submit for review (the job's editor). Job lock, then its ads (plan §4 order).
     *
     * @return array<string, mixed> the upload page as it is now
     *
     * @throws EditingRefused
     */
    public function submit(Agency $agency, User $user, string $jobUlid): array
    {
        EditingAccess::assertEditor($user);
        $found = (new EditingAssignments)->find($agency, $jobUlid);
        if ($found->editor_user_id !== $user->id) {
            throw EditingRefused::notFound();
        }
        $count = DB::transaction(function () use ($found, $user): int {
            $job = EditingJob::query()->withoutGlobalScopes()->whereKey($found->id)->lockForUpdate()->firstOrFail();
            if ($job->editor_user_id !== $user->id) {
                throw new EditingRefused(EditingRefused::NOT_YOUR_JOB, 'This job is no longer yours.', 409);
            }
            if ($job->state === EditingJob::ON_HOLD || $job->script_removed_at !== null) {
                throw new EditingRefused(EditingRefused::ON_HOLD, 'This job is waiting for footage.', 409);
            }
            if ($job->state !== EditingJob::EDITING) {
                throw new EditingRefused(EditingRefused::ALREADY_SUBMITTED, 'This job was already sent for review.', 409);
            }
            EditingAds::sync($job);
            $ads = EditingAd::query()->withoutGlobalScopes()->where('job_id', $job->id)->where('state', '!=', EditingAd::RETIRED)->orderBy('position')->lockForUpdate()->get();
            $missing = $ads->whereNull('current_version_id')->pluck('position')->values()->all();
            if ($ads->isEmpty() || $missing !== []) {
                throw new EditingRefused(EditingRefused::ADS_MISSING, 'Upload a version of every ad before you send the job for review.', 409, ['missing' => $missing]);
            }
            $open = EditingAdVersion::query()->withoutGlobalScopes()->where('job_id', $job->id)->whereIn('ad_id', $ads->pluck('id')->all())->whereIn('status', EditingAdVersion::OPEN)->exists();
            if ($open) {
                throw new EditingRefused(EditingRefused::UPLOAD_IN_PROGRESS, 'An upload of this job is still open. Finish it or cancel it first.', 409);
            }
            foreach ($ads as $ad) {
                $ad->state = EditingAd::IN_REVIEW;
                $ad->save();
            }
            $job->state = EditingJob::IN_REVIEW;
            $job->revision++;
            $job->save();
            Audit::log(action: AuditAction::EditingJobSubmitted, actor: $user, subject: $job, metadata: ['job_id' => $job->id, 'wave_id' => $job->wave_id, 'ad_count' => $ads->count()], agencyId: $job->agency_id);
            $id = $job->id;
            $by = $user->id;
            DB::afterCommit(static fn () => app(EditingNotifier::class)->submitted($id, $by));

            return $ads->count();
        });
        unset($count);

        return $this->page($agency, $user, $jobUlid);
    }

    /**
     * The deliverables of one wave. READ ONLY.
     *
     * @return array<string, mixed>
     *
     * @throws EditingRefused
     */
    public function deliverables(Agency $agency, User $user, string $waveUlid): array
    {
        $wave = Wave::query()->withoutGlobalScopes()->where('agency_id', $agency->id)->where('ulid', $waveUlid)->whereNull('deleted_at')->first() ?? throw EditingRefused::notFound();
        $isTeam = EditingAccess::isTeam($user);
        if (! $isTeam) {
            $holds = EditingAccess::isEditor($user) && EditingJob::query()->withoutGlobalScopes()->where('wave_id', $wave->id)->where('editor_user_id', $user->id)->exists();
            if (! $holds) {
                throw EditingRefused::notFound();
            }
        }
        $all = EditingJob::query()->withoutGlobalScopes()->where('wave_id', $wave->id)
            // Staging walk, part 4: no editor hears of a held job, not even as a number.
            ->when(! $isTeam, EditingJobs::whereNotHeld(...))
            ->orderBy('creator_id')->orderBy('id')->get();
        // PL-7.2 walk fix B3 (Pedram's ruling 2026-12-08, replacing "every job of a wave where they hold a job"): an editor's answer holds
        // ONLY the jobs that editor holds. Every other job of the wave is in the wave's totals as numbers and in nothing else: no
        // creator's or editor's name, no job id, no ad, thumbnail or state. The team sees every job.
        $jobs = $isTeam ? $all : $all->filter(static fn (EditingJob $j): bool => $j->editor_user_id !== null && (int) $j->editor_user_id === (int) $user->id)->values();
        $view = EditingAds::view($all);
        $versionIds = [];
        foreach ($view as $rows) {
            foreach ($rows as $r) {
                if ($r['ad']?->current_version_id !== null) {
                    $versionIds[] = $r['ad']->current_version_id;
                }
            }
        }
        $versions = EditingAdVersion::query()->withoutGlobalScopes()->whereIn('id', $versionIds)->get(['id', 'ulid', 'number', 'thumb_status', 'completed_at', 'job_id'])->keyBy('id');
        // Stage 2: a thumbnail link only where this person may open the version (the link route's own rule): the team everywhere, an
        // editor only on their own jobs (since B3 the only jobs in an editor's answer).
        $opens = $jobs->filter(static fn (EditingJob $j): bool => EditingAccess::worksOn($user, $j))->pluck('id')->all();
        $thumbs = AdThumbnailLinks::forVersions(array_values(array_map('intval', $versions->filter(static fn (EditingAdVersion $v): bool => in_array($v->job_id, $opens, true))->keys()->all())));
        $creators = Creator::query()->withoutGlobalScopes()->whereIn('id', $jobs->pluck('creator_id')->unique()->all())->get(['id', 'display_name'])->keyBy('id');
        $briefs = HandoffBrief::query()->withoutGlobalScopes()->whereIn('id', $jobs->pluck('brief_id')->unique()->all())->get(['id', 'wave_creator_id'])->keyBy('id');
        $slots = WaveCreator::query()->withoutGlobalScopes()->whereIn('id', $briefs->pluck('wave_creator_id')->all())->get(['id', 'market_id'])->keyBy('id');
        $markets = WaveMarket::query()->withoutGlobalScopes()->whereIn('id', $slots->pluck('market_id')->unique()->all())->get(['id', 'ulid', 'name', 'code'])->keyBy('id');
        $numbers = WaveScript::query()->withoutGlobalScopes()->whereIn('id', $jobs->pluck('script_id')->unique()->all())->pluck('number', 'id');
        $editors = User::query()->whereIn('id', $jobs->pluck('editor_user_id')->filter()->unique()->all())->get(['id', 'ulid', 'name'])->keyBy('id');

        // The "This wave" card: the wave's totals by state over EVERY job (numbers only).
        $totals = EditingAds::counts([]);
        foreach ($all as $job) {
            foreach (EditingAds::counts(array_map(static fn (array $r): array => ['state' => $r['state']], $view[$job->id] ?? [])) as $k => $n) {
                $totals[$k] += $n;
            }
        }
        $groups = [];
        foreach ($jobs as $job) {
            $rows = $view[$job->id] ?? [];
            $counts = EditingAds::counts(array_map(static fn (array $r): array => ['state' => $r['state']], $rows));
            $brief = $briefs->get($job->brief_id);
            $slot = $brief === null ? null : $slots->get($brief->wave_creator_id);
            $market = $slot === null ? null : $markets->get($slot->market_id);
            $editor = $job->editor_user_id === null ? null : $editors->get($job->editor_user_id);
            $key = (string) $job->creator_id;
            $groups[$key] ??= ['creator' => ['name' => $creators->get($job->creator_id)?->display_name, 'market' => $market === null ? null : ['id' => $market->ulid, 'name' => $market->name, 'code' => $market->code]], 'jobs' => []];
            $groups[$key]['jobs'][] = [
                'id' => $job->ulid,
                'state' => $job->state,
                'round' => $job->round,   // PL-7.3: the revision round (0 before any)
                'script_number' => (int) ($numbers[$job->script_id] ?? 0),
                'script_removed' => $job->script_removed_at !== null,
                'editor' => $editor === null ? null : ['id' => $editor->ulid, 'name' => $editor->name],
                'counts' => $counts,
                'can_open' => in_array($job->id, $opens, true),
                'ads' => array_map(static function (array $r) use ($versions, $thumbs): array {
                    $v = $r['ad']?->current_version_id === null ? null : $versions->get($r['ad']->current_version_id);

                    return [
                        'id' => $r['ad']?->ulid, 'position' => $r['position'], 'code' => $r['code'], 'state' => $r['state'],
                        'current_version' => $v === null ? null : ['id' => $v->ulid, 'number' => $v->number, 'thumbnail' => $v->thumb_status === EditingAdVersion::THUMB_READY,
                            'thumbnail_url' => $thumbs[$v->id] ?? null],
                    ];
                }, $rows),
            ];
        }
        $ready = $totals['total'] > 0 && $totals['approved'] === $totals['total'];

        return [
            'wave' => ['id' => $wave->ulid, 'name' => $wave->name],
            'read_only' => ! $isTeam,
            'creators' => array_values($groups),
            'counts' => $totals + ['jobs' => $all->count(), 'jobs_in_review' => $all->where('state', EditingJob::IN_REVIEW)->count(), 'jobs_changes_requested' => $all->where('state', EditingJob::CHANGES_REQUESTED)->count(), 'jobs_approved' => $all->where('state', EditingJob::APPROVED)->count(), 'creators' => $all->pluck('creator_id')->unique()->count()],
            'ready_for_client' => $ready,
            // The honest reason, as a code and the two numbers it is made of: "0 of 12 ads approved".
            'not_ready_reason' => $ready ? null : ($totals['total'] === 0 ? 'no_ads' : 'not_all_approved'),
            'approved_of_total' => ['approved' => $totals['approved'], 'total' => $totals['total']],
            // Staging walk C15: the team's line "All N ads approved by the client on <date>", only while the client's review of ads is on.
        ] + ($isTeam && ClientAdReviewEnabled::active() ? ['client_approved' => WaveAdsApproved::of($wave, Brand::query()->withoutGlobalScopes()->whereKey($wave->brand_id)->firstOrFail())] : []);
    }

    /**
     * The reported numbers against the wave's spec. INFORMATION ONLY: `matches`, `outside` or `unknown` (nothing reported, or no rule).
     *
     * @param  array<string, mixed>  $spec
     * @return array{format: string, length: string}
     */
    public static function specCheck(?int $width, ?int $height, ?int $durationMs, array $spec): array
    {
        $format = 'unknown';
        if ($width !== null && $height !== null && $width > 0 && $height > 0) {
            $format = 'outside';
            foreach ((array) ($spec['aspect_ratios'] ?? []) as $ratio) {
                [$w, $h] = array_map('intval', explode(':', (string) $ratio) + [1 => 0]);
                if ($w > 0 && $h > 0 && abs(($width / $height) - ($w / $h)) / ($w / $h) < self::RATIO_TOLERANCE) {
                    $format = 'matches';
                }
            }
        }
        $length = 'unknown';
        $min = $spec['min_seconds'] ?? null;
        $max = $spec['max_seconds'] ?? null;
        if ($durationMs !== null && ($min !== null || $max !== null)) {
            $seconds = $durationMs / 1000;
            $length = ($min === null || $seconds >= (int) $min) && ($max === null || $seconds <= (int) $max) ? 'matches' : 'outside';
        }

        return ['format' => $format, 'length' => $length];
    }

    /**
     * @param  array<string, mixed>  $spec
     * @param  Collection<int, User>  $users
     * @param  array<int, string>  $thumbs  version id => thumbnail link ({@see AdThumbnailLinks})
     * @return array<string, mixed>
     */
    private function presentVersion(EditingAdVersion $v, array $spec, Collection $users, array $thumbs): array
    {
        $by = $v->uploaded_by_user_id === null ? null : $users->get($v->uploaded_by_user_id);

        return [
            'id' => $v->ulid,
            'number' => $v->number,
            'bytes' => $v->actual_bytes ?? $v->declared_bytes,
            'container' => $v->container,
            'file_name' => $v->original_filename,
            'reported' => ['width' => $v->reported_width, 'height' => $v->reported_height, 'duration_ms' => $v->reported_duration_ms],
            'spec_check' => self::specCheck($v->reported_width, $v->reported_height, $v->reported_duration_ms, $spec),
            // NULL: the uploader's account is gone ("a former team member", ruling R2).
            'uploaded_by' => $by === null ? null : ['id' => $by->ulid, 'name' => $by->name],
            'uploaded_at' => $v->completed_at?->toIso8601String(),
            'thumbnail' => $v->thumb_status === EditingAdVersion::THUMB_READY,
            'thumbnail_url' => $thumbs[$v->id] ?? null,
        ];
    }
}
