<?php

declare(strict_types=1);

namespace App\Modules\Editing\Services;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Facades\Audit;
use App\Modules\Brands\Models\Brand;
use App\Modules\Creators\Models\Creator;
use App\Modules\Editing\Models\EditingJob;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Footage\FootageStorage;
use App\Modules\Strategy\Footage\FootageStorageFailed;
use App\Modules\Strategy\Models\FootageClip;
use App\Modules\Strategy\Models\FootageExtra;
use App\Modules\Strategy\Models\FootageSlot;
use App\Modules\Strategy\Models\FootageSubmission;
use App\Modules\Strategy\Models\HandoffBrief;
use App\Modules\Strategy\Models\WaveCreator;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Strategy\Models\WaveScriptVersion;
use App\Modules\Strategy\Services\ScriptConcept;
use App\Modules\Waves\Models\Wave;
use App\Modules\Waves\Models\WaveMarket;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * PL-7.1 (plan §2, P4, Q8, Q9): what an editor and the agency read about jobs.
 *
 *  - The list: an editor sees `mine` (their jobs) or `pool` (the open pool); the team (admin, manager, staff) sees every job of the agency.
 *  - The job page: the FROZEN script version the brief carries (every language of it, never the live script), the CURRENT APPROVED clips of
 *    this script with the creator's "what I said" text, the creator's extra files of this script, the wave's spec, the strategist's notes
 *    and the brand kit. Of the creator: the name and the market only (no city, no contact, no persona text).
 *  - Links: one POST per batch of at most five files, made just before each download, five minutes, `attachment`, named from codes and
 *    ids only. Only the job's editor and the team get them (an editor previewing a pool job gets none). Never stored, logged or audited
 *    with the link; the audit row holds the job and the file id.
 */
final class EditingJobReader
{
    public const int LINK_MINUTES = 5;

    public const int LINKS_PER_CALL = 5;

    public function __construct(private readonly FootageStorage $storage) {}

    /**
     * @return list<array<string, mixed>>
     *
     * @throws EditingRefused
     */
    public function list(Agency $agency, User $user, string $scope, ?string $waveUlid): array
    {
        $q = EditingJob::query()->withoutGlobalScopes()->where('agency_id', $agency->id);
        if (EditingAccess::isEditor($user)) {
            match ($scope) {
                'mine' => $q->where('editor_user_id', $user->id),
                'pool' => EditingJobs::wherePool($q),
                default => throw new EditingRefused(EditingRefused::INVALID, 'Choose your jobs or the pool.', 422),
            };
        } else {
            EditingAccess::assertTeam($user);
            if ($scope !== 'all') {
                throw new EditingRefused(EditingRefused::INVALID, 'The agency sees all jobs.', 422);
            }
        }
        if ($waveUlid !== null) {
            $waveId = Wave::query()->withoutGlobalScopes()->where('agency_id', $agency->id)->where('ulid', $waveUlid)->value('id');
            $q->where('wave_id', $waveId ?? 0);
        }
        // The held jobs first (staging walk, part 4): they wait for the agency. An editor's list never holds one.
        $jobs = $q->orderByRaw('case when held_at is not null and released_at is null then 0 else 1 end')->orderBy('due_on')->orderBy('id')->limit(500)->get();

        return $this->rows($jobs, $user);
    }

    /** @return array{assigned_to_me: int, due_this_week: int, ready_to_edit: int, changes_requested: int} */
    public function counts(Agency $agency, User $editor): array
    {
        EditingAccess::assertEditor($editor);
        $mine = EditingJob::query()->withoutGlobalScopes()->where('agency_id', $agency->id)->where('editor_user_id', $editor->id)->whereNull('script_removed_at');
        $pool = EditingJob::query()->withoutGlobalScopes()->where('agency_id', $agency->id);
        EditingJobs::wherePool($pool);

        return [
            'assigned_to_me' => (clone $mine)->whereNotIn('state', [EditingJob::APPROVED])->count(),
            'due_this_week' => (clone $mine)->whereNotIn('state', [EditingJob::APPROVED])->whereNotNull('due_on')->where('due_on', '<=', Carbon::now()->endOfWeek()->toDateString())->count(),
            'ready_to_edit' => $pool->count(),
            'changes_requested' => (clone $mine)->where('state', EditingJob::CHANGES_REQUESTED)->count(),
        ];
    }

    /**
     * @return array<string, mixed>
     *
     * @throws EditingRefused
     */
    public function show(Agency $agency, User $user, string $jobUlid): array
    {
        $job = $this->visibleJob($agency, $user, $jobUlid);
        $row = $this->rows(collect([$job]), $user)[0];
        $brief = HandoffBrief::query()->withoutGlobalScopes()->whereKey($job->brief_id)->firstOrFail();
        $version = WaveScriptVersion::query()->withoutGlobalScopes()->whereKey($job->script_version_id)->firstOrFail();
        $wave = Wave::query()->withoutGlobalScopes()->whereKey($job->wave_id)->firstOrFail();
        $works = EditingAccess::worksOn($user, $job);

        return $row + [
            'script' => ['number' => (int) WaveScript::query()->withoutGlobalScopes()->whereKey($job->script_id)->value('number'), 'version' => $version->number,
                // Without the concept: the editor works from the script and the edit specification (staging walk, part 2).
                'content' => array_diff_key($version->content, [ScriptConcept::KEY => 1])],
            'spec' => WaveEditingSpec::present($wave),
            'notes' => $job->notes,
            'notes_updated_at' => $job->notes_updated_at?->toIso8601String(),
            'footage' => $this->footage($job, $brief),
            'extras' => $this->extras($job, $brief),
            'kit' => $works ? BrandKit::presentList((int) $wave->brand_id) : [],
            'can' => [
                'download' => $works,
                'claim' => EditingAccess::isEditor($user) && EditingJobs::inPool($job),
                'release' => $job->editor_user_id !== null && (EditingAccess::canManage($user) || ($job->editor_user_id === $user->id && ! EditingJobs::cutExists($job))),
                'release_to_pool' => EditingAccess::canManage($user) && EditingJobs::canRelease($job),
                'assign' => EditingAccess::canManage($user) && $job->state !== EditingJob::ON_HOLD && $job->script_removed_at === null,
                'edit_notes' => EditingAccess::isTeam($user),
                'edit_due' => EditingAccess::canManage($user),
                'message' => $works,
            ],
        ];
    }

    /**
     * Short links for up to five files of THIS job: a current approved clip of this script, or a ready extra file of this script.
     *
     * @param  list<string>  $fileUlids
     * @return list<array{id: string, url: string, expires_in: int}>
     *
     * @throws EditingRefused
     */
    public function links(Agency $agency, User $user, string $jobUlid, array $fileUlids): array
    {
        $fileUlids = array_values(array_unique($fileUlids));
        if ($fileUlids === [] || count($fileUlids) > self::LINKS_PER_CALL) {
            throw new EditingRefused(EditingRefused::INVALID, 'Ask for between 1 and '.self::LINKS_PER_CALL.' files at a time.', 422);
        }
        $job = (new EditingAssignments)->find($agency, $jobUlid);
        if (! EditingAccess::worksOn($user, $job)) {
            throw EditingRefused::notFound();
        }
        $brief = HandoffBrief::query()->withoutGlobalScopes()->whereKey($job->brief_id)->firstOrFail();
        $number = (int) WaveScript::query()->withoutGlobalScopes()->whereKey($job->script_id)->value('number');
        $clips = [];
        foreach ($this->approvedClips($job, $brief) as $c) {
            $clips[$c['clip']->ulid] = $c;
        }
        $extras = $this->readyExtras($job, $brief)->keyBy('ulid');

        $out = [];
        $audit = [];
        foreach ($fileUlids as $ulid) {
            if (isset($clips[$ulid])) {
                $c = $clips[$ulid];
                $name = sprintf('S%d-%s-%s-%s.%s', $number, $c['slot']->code ?? $c['slot']->kind.'-'.$c['slot']->position, $c['slot']->lane, strtolower($c['clip']->ulid), $c['clip']->container ?? 'bin');
                $key = $c['clip']->object_key;
                $audit[] = ['clip' => $c['clip']->id];
            } elseif ($extras->has($ulid)) {
                /** @var FootageExtra $e */
                $e = $extras->get($ulid);
                $name = sprintf('S%d-extra-%s.%s', $number, strtolower($e->ulid), $e->container ?? 'bin');
                $key = $e->object_key;
                $audit[] = ['extra' => $e->id];
            } else {
                throw EditingRefused::notFound();
            }
            try {
                $url = $this->storage->presignGet($key, self::LINK_MINUTES, 'attachment; filename="'.$name.'"', 'application/octet-stream');
            } catch (FootageStorageFailed) {
                throw new EditingRefused(EditingRefused::STORAGE_UNAVAILABLE, 'The link could not be made right now. Try again in a moment.', 502);
            }
            $out[] = ['id' => $ulid, 'url' => $url, 'expires_in' => self::LINK_MINUTES * 60];
        }
        foreach ($audit as $ids) {
            Audit::log(
                action: AuditAction::EditingFootageDownloaded,
                actor: $user,
                subject: $job,
                metadata: isset($ids['clip'])
                    ? ['job_id' => $job->id, 'wave_id' => $job->wave_id, 'footage_clip_id' => $ids['clip']]
                    : ['job_id' => $job->id, 'wave_id' => $job->wave_id, 'footage_extra_id' => $ids['extra'] ?? null],
                agencyId: $job->agency_id,
            );
        }

        return $out;
    }

    /** @throws EditingRefused */
    public function visibleJob(Agency $agency, User $user, string $jobUlid): EditingJob
    {
        $job = (new EditingAssignments)->find($agency, $jobUlid);
        if (! EditingAccess::maySee($user, $job)) {
            throw EditingRefused::notFound();
        }

        return $job;
    }

    /**
     * @param  Collection<int, EditingJob>  $jobs
     * @return list<array<string, mixed>>
     */
    private function rows(Collection $jobs, User $viewer): array
    {
        if ($jobs->isEmpty()) {
            return [];
        }
        $waves = Wave::query()->withoutGlobalScopes()->whereIn('id', $jobs->pluck('wave_id')->unique()->all())->get(['id', 'ulid', 'name', 'brand_id'])->keyBy('id');
        $brands = Brand::withTrashed()->withoutGlobalScopes()->whereIn('id', $waves->pluck('brand_id')->unique()->all())->get(['id', 'ulid', 'name'])->keyBy('id');
        $creators = Creator::query()->withoutGlobalScopes()->whereIn('id', $jobs->pluck('creator_id')->unique()->all())->get(['id', 'display_name', 'user_id'])->keyBy('id');
        $briefs = HandoffBrief::query()->withoutGlobalScopes()->whereIn('id', $jobs->pluck('brief_id')->unique()->all())->get(['id', 'wave_creator_id'])->keyBy('id');
        $slots = WaveCreator::query()->withoutGlobalScopes()->whereIn('id', $briefs->pluck('wave_creator_id')->all())->get(['id', 'ulid', 'market_id'])->keyBy('id');
        $markets = WaveMarket::query()->withoutGlobalScopes()->whereIn('id', $slots->pluck('market_id')->unique()->all())->get(['id', 'ulid', 'name', 'code'])->keyBy('id');
        $numbers = WaveScript::query()->withoutGlobalScopes()->whereIn('id', $jobs->pluck('script_id')->unique()->all())->pluck('number', 'id');
        $editors = User::query()->whereIn('id', $jobs->pluck('editor_user_id')->filter()->unique()->all())->get(['id', 'ulid', 'name'])->keyBy('id');
        // PL-7.2: the ads of each job, counted per state (read only: slots not yet made count as empty).
        $ads = EditingAds::view($jobs);
        // Stage 2: one thumbnail per row, the first ad (in order) whose current version has one, only on a job this person works on
        // (the link route's rule): a pool preview never shows another editor's cut.
        $firstVersion = [];
        foreach ($jobs as $job) {
            if (! EditingAccess::worksOn($viewer, $job)) {
                continue;
            }
            foreach ($ads[$job->id] ?? [] as $r) {
                if ($r['ad']?->current_version_id !== null) {
                    $firstVersion[$job->id][] = (int) $r['ad']->current_version_id;
                }
            }
        }
        $thumbs = AdThumbnailLinks::forVersions(array_values(array_merge([], ...array_values($firstVersion))));

        $out = [];
        foreach ($jobs as $job) {
            $wave = $waves->get($job->wave_id);
            $brand = $wave === null ? null : $brands->get($wave->brand_id);
            $creator = $creators->get($job->creator_id);
            $brief = $briefs->get($job->brief_id);
            $slot = $brief === null ? null : $slots->get($brief->wave_creator_id);
            $market = $slot === null ? null : $markets->get($slot->market_id);
            $editor = $job->editor_user_id === null ? null : $editors->get($job->editor_user_id);

            $out[] = [
                'id' => $job->ulid,
                'state' => $job->state,
                'in_pool' => EditingJobs::inPool($job),
                'held' => EditingJobs::isHeld($job),
                'script_removed' => $job->script_removed_at !== null,
                'script_changed_at' => $job->script_changed_at?->toIso8601String(),
                'script_number' => (int) ($numbers[$job->script_id] ?? 0),
                // PL-7.3 Stage 2: the wave creator (the board card's slot, as the drawer's `wave_handoff.review.slot`), so the board
                // card drawer finds this creator's job. An id only.
                'slot' => $slot?->ulid,
                'creator' => ['name' => $creator?->display_name, 'market' => $market === null ? null : ['id' => $market->ulid, 'name' => $market->name, 'code' => $market->code]],
                'wave' => $wave === null ? null : ['id' => $wave->ulid, 'name' => $wave->name],
                'brand' => $brand === null ? null : ['id' => $brand->ulid, 'name' => $brand->name],
                'editor' => $editor === null ? null : ['id' => $editor->ulid, 'name' => $editor->name],
                'assignment_source' => $job->assignment_source,
                'assigned_at' => $job->assigned_at?->toIso8601String(),
                'started_at' => $job->started_at?->toIso8601String(),
                'due_on' => $job->due_on?->toDateString(),
                'revision' => $job->revision,
                'round' => $job->round,   // PL-7.3: the revision round (0 before any)
                'ads' => EditingAds::counts($ads[$job->id] ?? []),
                'thumbnail_url' => self::firstThumb($firstVersion[$job->id] ?? [], $thumbs),
            ];
        }

        return $out;
    }

    /**
     * @param  list<int>  $versionIds  the job's current versions, in ad order
     * @param  array<int, string>  $thumbs
     */
    private static function firstThumb(array $versionIds, array $thumbs): ?string
    {
        foreach ($versionIds as $id) {
            if (isset($thumbs[$id])) {
                return $thumbs[$id];
            }
        }

        return null;
    }

    /** @return list<array<string, mixed>> one entry per block (hook, line, B-roll) of this script, with its approved files */
    private function footage(EditingJob $job, HandoffBrief $brief): array
    {
        $groups = [];
        foreach ($this->approvedClips($job, $brief) as $c) {
            $groups[$c['slot']->kind.'|'.$c['slot']->ref][] = $c;
        }
        $out = [];
        foreach ($groups as $group) {
            $first = $group[0];
            $video = null;
            foreach ($group as $c) {
                $video ??= $c['slot']->lane === FootageSlot::VIDEO ? $c : null;
            }
            $out[] = [
                'kind' => $first['slot']->kind,
                'ref' => $first['slot']->ref,
                'code' => $first['slot']->code,
                'position' => $first['slot']->position,
                'said_text' => ($video ?? $first)['slot']->said_text,
                'files' => array_map(static fn (array $c): array => [
                    'id' => $c['clip']->ulid, 'lane' => $c['slot']->lane, 'container' => $c['clip']->container, 'bytes' => $c['clip']->actual_bytes ?? $c['clip']->declared_bytes,
                ], $group),
            ];
        }

        return $out;
    }

    /** @return list<array<string, mixed>> */
    private function extras(EditingJob $job, HandoffBrief $brief): array
    {
        return array_values($this->readyExtras($job, $brief)->map(static fn (FootageExtra $e): array => [
            'id' => $e->ulid, 'kind' => $e->kind, 'container' => $e->container, 'bytes' => $e->actual_bytes ?? $e->declared_bytes, 'note' => $e->note,
        ])->all());
    }

    /** @return list<array{clip: FootageClip, slot: FootageSlot}> the CURRENT, APPROVED clip of every visible slot of this job's script */
    private function approvedClips(EditingJob $job, HandoffBrief $brief): array
    {
        $submission = FootageSubmission::query()->withoutGlobalScopes()->where('brief_id', $brief->id)->first();
        if ($submission === null) {
            return [];
        }
        $slots = FootageSlot::query()->withoutGlobalScopes()->where('submission_id', $submission->id)->where('script_id', $job->script_id)
            ->whereNull('retired_at')->where('state', FootageSlot::APPROVED)->whereNotNull('current_clip_id')->orderBy('position')->orderBy('id')->get();
        $clips = FootageClip::query()->withoutGlobalScopes()->whereIn('id', $slots->pluck('current_clip_id')->all())->where('status', FootageClip::UPLOADED)->whereNull('object_deleted_at')->get()->keyBy('id');

        $out = [];
        foreach ($slots as $s) {
            $clip = $s->current_clip_id === null ? null : $clips->get($s->current_clip_id);
            if ($clip instanceof FootageClip) {
                $out[] = ['clip' => $clip, 'slot' => $s];
            }
        }

        return $out;
    }

    /** @return Collection<int, FootageExtra> */
    private function readyExtras(EditingJob $job, HandoffBrief $brief): Collection
    {
        $submission = FootageSubmission::query()->withoutGlobalScopes()->where('brief_id', $brief->id)->first();

        return $submission === null ? collect() : FootageExtra::query()->withoutGlobalScopes()->where('submission_id', $submission->id)->where('script_id', $job->script_id)
            ->where('status', FootageExtra::READY)->whereNull('removed_at')->whereNull('object_deleted_at')->orderBy('id')->get();
    }
}
