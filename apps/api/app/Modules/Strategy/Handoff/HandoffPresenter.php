<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Handoff;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Campaigns\Models\AssignmentCandidateMarker;
use App\Modules\Campaigns\Models\CampaignAssignment;
use App\Modules\Editing\Services\EditingHandoffState;
use App\Modules\Strategy\Enums\ScriptStatus;
use App\Modules\Strategy\Features\HandoffEnabled;
use App\Modules\Strategy\Footage\FootagePresenter;
use App\Modules\Strategy\Models\HandoffBrief;
use App\Modules\Strategy\Models\HandoffBriefVersion;
use App\Modules\Strategy\Models\HandoffBriefVersionScript;
use App\Modules\Strategy\Models\WaveCreator;
use App\Modules\Strategy\Models\WaveCreatorDecision;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Strategy\Services\ClientAnswers;
use App\Modules\Strategy\Services\WaveCreatorSource;
use App\Modules\Waves\Models\Wave;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * PL-6.2: the `handoff` node of a slot on the agency's Creators step: ready or not (and why), and once sent, where it stands
 * (sent, viewed, acknowledged, overdue, declined) and whether a newer approved script is waiting to be sent. A constant number of
 * queries for the whole wave, however many briefs: the briefs, their current version rows and the approved version ids are each read
 * once. Called only with the hand-off flag on (the caller checks), so a normal campaign pays nothing and serves no new key.
 */
final class HandoffPresenter
{
    /**
     * Staging walk C4, C8, C10: the same `handoff` node for the Scripts step, so a script says "Ready to send to the creator" and then where
     * its creator's brief, footage and editing are. Empty with the hand-off off: the answer gains no key and no query. Never the reason a
     * creator declined (that is on the creator's card, for admins and managers).
     *
     * @param  EloquentCollection<int, WaveCreator>  $slots  with `creator`
     * @return array<int, array<string, mixed>> keyed by slot id: `handoff`, and `not_told_yet` for an applicant nobody told yet
     */
    public static function forScripts(Wave $wave, EloquentCollection $slots): array
    {
        if ($slots->isEmpty() || ! HandoffEnabled::active()) {
            return [];
        }
        $slots->loadMissing('creator.user');
        ['assignments' => $assignments] = WaveCreatorSource::maps($wave, WaveCreatorSource::campaign($wave));
        $untold = $assignments->isEmpty() ? [] : AssignmentCandidateMarker::query()->whereIn('assignment_id', $assignments->pluck('id')->all())
            ->where('hidden', true)->whereNull('revealed_at')->pluck('assignment_id')->all();
        /** @var Collection<int, Collection<int, WaveCreatorDecision>> $decisions */
        $decisions = ClientAnswers::creatorHistoryByWave($wave->id);
        $nodes = self::forWave($wave, $slots, $assignments, $decisions);

        $out = [];
        foreach ($slots as $slot) {
            $assignment = $assignments->get($slot->creator_id);
            $out[$slot->id] = ['handoff' => $nodes[$slot->id]] + ($assignment !== null && in_array($assignment->id, $untold, true) ? ['not_told_yet' => true] : []);
        }

        return $out;
    }

    /**
     * @param  Collection<int, WaveCreator>  $slots
     * @param  Collection<int, CampaignAssignment>  $assignments  keyed by creator id
     * @param  Collection<int, Collection<int, WaveCreatorDecision>>  $decisions
     * @param  bool  $withReason  the creator's reason for declining: only for an admin or manager (staff and clients never read it)
     * @return array<int, array<string, mixed>> keyed by slot id
     */
    public static function forWave(Wave $wave, Collection $slots, Collection $assignments, Collection $decisions, ?CarbonImmutable $now = null, bool $withReason = false): array
    {
        $now ??= CarbonImmutable::now();
        $rows = HandoffReadiness::forWave($wave, $slots, $assignments, $decisions);

        $briefs = collect($rows)->pluck('brief')->filter()->keyBy('id');
        $sent = [];   // brief id => [script id => script version id]
        if ($briefs->isNotEmpty()) {
            $versions = HandoffBriefVersion::query()->whereIn('brief_id', $briefs->keys()->all())->get(['id', 'brief_id', 'number']);
            $currentIds = [];
            foreach ($versions as $v) {
                if ($v->number === $briefs[$v->brief_id]->current_version) {
                    $currentIds[$v->id] = $v->brief_id;
                }
            }
            foreach (HandoffBriefVersionScript::query()->whereIn('version_id', array_keys($currentIds))->get(['version_id', 'script_id', 'script_version_id']) as $r) {
                $sent[$currentIds[$r->version_id]][$r->script_id] = $r->script_version_id;
            }
        }

        $live = $briefs->isEmpty() ? [] : WaveScript::query()->where('wave_id', $wave->id)->whereNotNull('wave_creator_id')->whereNull('archived_at')
            ->whereIn('wave_creator_id', $slots->pluck('id')->all())->get(['id', 'wave_creator_id', 'status'])->groupBy('wave_creator_id');
        $approvedIds = $live === [] ? [] : ClientAnswers::scriptApprovedVersionIds(array_values($live->flatten(1)->pluck('id')->map(static fn ($id): int => (int) $id)->all()));

        // F2: the dates each creator already works on another campaign (information only; one query for the wave).
        $others = $wave->campaign_id === null ? [] : CampaignWorkEntry::othersByCreator(array_values($slots->pluck('creator_id')->map(static fn ($id): int => (int) $id)->all()), (int) $wave->campaign_id);

        $agency = Agency::query()->withoutGlobalScopes()->find($wave->agency_id);
        $windowEnd = $agency === null ? $now->addDays(60)->toDateString()
            : (HandoffSettings::of($wave, $agency)['upload_by_on'] ?? max($wave->go_live_on->toDateString(), $now->toDateString()));

        $footage = FootagePresenter::summaries($briefs->keys()->map(static fn ($id): int => (int) $id)->values()->all());

        // Staging walk C10: where the editing of each script is, once there is a job (the footage was approved). Nothing with editing off.
        $editing = EditingHandoffState::forBriefs(array_values(array_map('intval', $briefs->keys()->all())));

        $out = [];
        foreach ($slots as $slot) {
            $row = $rows[$slot->id];
            // Only the ranges that touch the brief's days: today to its upload-by date (the sent brief's, else the wave's held or rule date).
            $until = $row['brief']?->upload_due_on?->toDateString() ?? $windowEnd;
            $otherWork = array_values(array_filter($others[$slot->creator_id] ?? [], static fn (array $r): bool => $r['from'] <= $until));
            /** @var HandoffBrief|null $brief */
            $brief = $row['brief'];
            if ($brief === null) {
                $out[$slot->id] = ['ready' => $row['ready'], 'reasons' => $row['reasons'], 'state' => 'not_sent', 'other_work' => $otherWork];

                continue;
            }

            $state = 'sent';
            if ($brief->declined_at !== null) {
                $state = 'declined';
            } elseif ($brief->acknowledged_at !== null) {
                $state = 'acknowledged';
            } elseif ($slot->creator !== null && $now->greaterThan(HandoffClock::endOf($brief->ack_due_on->toDateString(), $slot->creator))) {
                $state = 'overdue';
            } elseif ($brief->viewed_at !== null) {
                $state = 'viewed';
            }

            $currentSet = [];
            foreach (($live[$slot->id] ?? new Collection) as $script) {
                $currentSet[$script->id] = $approvedIds[$script->id] ?? null;
            }
            $allApproved = $currentSet !== [] && ! in_array(null, $currentSet, true)
                && ! ($live[$slot->id] ?? new Collection)->contains(fn ($s): bool => $s->status !== ScriptStatus::Approved);

            $out[$slot->id] = [
                'ready' => false,
                'reasons' => $row['reasons'],
                'state' => $state,
                'sent_at' => $brief->sent_at->toIso8601String(),
                'version' => $brief->current_version,
                'viewed_at' => $brief->viewed_at?->toIso8601String(),
                'acknowledged_at' => $brief->acknowledged_at?->toIso8601String(),
                'declined_at' => $brief->declined_at?->toIso8601String(),
            ] + ($withReason && $brief->declined_at !== null ? ['decline_reason' => $brief->decline_reason] : []) + [
                'dates' => [
                    'acknowledge_by' => $brief->ack_due_on->toDateString(),
                    'film_by' => $brief->film_due_on->toDateString(),
                    'upload_by' => $brief->upload_due_on->toDateString(),
                ],
                // A newer approved script is waiting: every live script approved, and the set differs from what the creator holds.
                'update_pending' => $brief->declined_at === null && $allApproved && $currentSet !== ($sent[$brief->id] ?? []),
                'other_work' => $otherWork,
            ] + (isset($footage[$brief->id]) ? ['footage' => $footage[$brief->id]] : []) + (isset($editing[$brief->id]) ? ['editing' => $editing[$brief->id]] : []);
        }

        return $out;
    }
}
