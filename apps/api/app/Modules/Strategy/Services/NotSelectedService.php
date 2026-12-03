<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Services;

use App\Core\Tenancy\BelongsToAgencyScope;
use App\Modules\Brands\Models\Brand;
use App\Modules\Campaigns\Enums\AssignmentStatus;
use App\Modules\Campaigns\Models\AssignmentCandidateMarker;
use App\Modules\Campaigns\Models\AssignmentNotSelectedNotice;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\CampaignApplication;
use App\Modules\Campaigns\Models\CampaignAssignment;
use App\Modules\Campaigns\Services\AssignmentNotSelectedNotifier;
use App\Modules\Campaigns\Services\CampaignAssignmentStateMachine;
use App\Modules\Creators\Models\CreatorAvailabilityBlock;
use App\Modules\Identity\Models\User;
use App\Modules\Messaging\Services\MessageService;
use App\Modules\Messaging\Services\MessageThreadService;
use App\Modules\Portal\Models\WaveClientCreator;
use App\Modules\Strategy\Enums\CreatorDecisionStatus;
use App\Modules\Strategy\Models\WaveCreator;
use App\Modules\Waves\Models\Wave;
use App\Modules\Waves\Models\WaveMarket;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * PL-6.1 rulings 7 to 10: "NOT SELECTED" for one creator of a wave, and for all the remaining candidates.
 *
 * One creator, one transaction under the wave lock (so a failure for one never undoes another), then the message AFTER the commit.
 * What it does, in one place: ends the assignment (`assignment.not_selected`); frees any block (a hold that exists); archives the
 * creator's live scripts; removes the client's share tick; moves the card to Dropped; reveals a silent applicant's outcome (and
 * only that); stores the optional note. What it deliberately keeps: the slot (it shows "Not selected"), the client's earlier
 * answers and comments (agency-side history). The client is not told.
 */
final class NotSelectedService
{
    public const int BULK_CAP = 100;

    /** @var list<string> board stages from which a creator is working: "not selected" no longer applies */
    public const array IN_WORK_STAGES = ['filming', 'submitted', 'in_edits', 'client_review', 'approved'];

    public function __construct(
        private readonly CampaignAssignmentStateMachine $machine,
        private readonly AssignmentNotSelectedNotifier $notifier,
        private readonly WaveCreatorService $creators,
        private readonly MessageThreadService $threads,
        private readonly MessageService $messages,
    ) {}

    /**
     * @return array{told: bool, assignment_ulid: string}
     *
     * @throws NotSelectedRefused
     * @throws StrategyRuleViolation
     */
    public function one(Brand $brand, Wave $wave, User $actor, string $slotUlid, ?string $note, bool $confirmApproved, ?string $batchUlid = null): array
    {
        StrategyGuard::assertBrandWritable($brand);
        $note = self::cleanNote($note);

        /** @var CampaignAssignment $ended */
        $ended = WaveCreatorGuard::transaction($wave, function (Wave $locked) use ($actor, $slotUlid, $note, $confirmApproved, $batchUlid): CampaignAssignment {
            $slot = $this->creators->lockedSlot($locked, $slotUlid);
            $campaign = WaveCreatorSource::campaign($locked) ?? throw StrategyRuleViolation::creatorCampaignRequired();
            $assignment = $this->lockedAssignment($locked, $campaign, $slot);

            $this->assertAllowed($locked, $slot, $campaign, $assignment, $confirmApproved);

            $this->machine->endNotSelected($assignment, $actor, ['wave' => $locked->ulid, 'has_note' => $note !== null]);

            // A block or a hold that exists is freed (a candidate has none; an assignment that predates the flag may).
            CreatorAvailabilityBlock::query()->where('assignment_id', $assignment->id)->delete();

            // A silent applicant now learns ONE thing: the outcome (R-F). Nothing about having been a candidate.
            AssignmentCandidateMarker::query()->where('assignment_id', $assignment->id)->where('hidden', true)->whereNull('revealed_at')
                ->update(['revealed_at' => now(), 'reveal_reason' => AssignmentCandidateMarker::REASON_NOT_SELECTED]);

            // The wave slot stays. Its scripts are archived (not deleted: the agency's work), the share tick goes (the brand's people
            // no longer see the creator); the client's earlier answers and comments stay as the agency's history.
            if (ScriptArchive::liveOf($slot)->isNotEmpty()) {
                ScriptArchive::archive($locked, $slot, WaveMarket::query()->findOrFail($slot->market_id), $actor);
            }
            WaveClientCreator::query()->where('wave_creator_id', $slot->id)->delete();
            WaveCreatorBoardRules::drop($locked, $slot, $actor);

            if ($note !== null) {
                AssignmentNotSelectedNotice::query()->create([
                    'ulid' => (string) Str::ulid(), 'agency_id' => $locked->agency_id, 'wave_id' => $locked->id, 'assignment_id' => $assignment->id,
                    'creator_id' => $assignment->creator_id, 'note' => $note, 'batch_ulid' => $batchUlid, 'created_by_user_id' => $actor->id,
                    'created_at' => Carbon::now(),
                ]);
            }

            return $assignment;
        });

        // After the commit. A failure above sent nothing.
        $told = $this->notifier->notify($ended->fresh(['creator.user', 'campaign']) ?? $ended, $actor);

        // The agency's chat records what happened (ruling B). Agency-only: the creator's feed filters these lines out.
        $this->messages->writeSystemMessage($this->threads->forAssignment($ended), $told ? 'assignment.not_selected' : 'assignment.not_selected_silent');

        return ['told' => $told, 'assignment_ulid' => $ended->ulid];
    }

    /**
     * "All remaining candidates": the INVITED and ACCEPTED candidates the agency ticked, never a pending application. Each creator is
     * handled separately; a refusal for one is a line in the result, never a rollback of the others.
     *
     * @param  list<string>  $slotUlids
     * @return array{results: list<array{slot: string, outcome: string, code: string|null}>, told: int, not_told: int, pending_applications: int}
     */
    public function many(Brand $brand, Wave $wave, User $actor, array $slotUlids, ?string $note, bool $confirmApproved): array
    {
        $batch = (string) Str::ulid();
        $results = [];
        $told = 0;
        $notTold = 0;
        foreach (array_slice(array_values(array_unique($slotUlids)), 0, self::BULK_CAP) as $slotUlid) {
            try {
                $one = $this->one($brand, $wave, $actor, $slotUlid, $note, $confirmApproved, $batch);
                $one['told'] ? $told++ : $notTold++;
                $results[] = ['slot' => $slotUlid, 'outcome' => $one['told'] ? 'told' : 'ended_not_told', 'code' => null];
            } catch (NotSelectedRefused $e) {
                $results[] = ['slot' => $slotUlid, 'outcome' => 'refused', 'code' => $e->errorCode];
            } catch (StrategyRuleViolation $e) {
                $results[] = ['slot' => $slotUlid, 'outcome' => 'refused', 'code' => 'not_selected.unavailable'];
            }
        }

        return ['results' => $results, 'told' => $told, 'not_told' => $notTold, 'pending_applications' => $this->pendingApplications($wave)];
    }

    /** How many applications on the wave's campaign are still pending: the dialog says it, and "all remaining" never touches them. */
    public function pendingApplications(Wave $wave): int
    {
        if ($wave->campaign_id === null) {
            return 0;
        }

        return CampaignApplication::query()->withoutGlobalScope(BelongsToAgencyScope::class)
            ->where('agency_id', $wave->agency_id)->where('campaign_id', $wave->campaign_id)->where('status', 'pending')->count();
    }

    /**
     * The creators "all remaining candidates" would reach: a slot whose creator has an invited, countered, accepted or contracted
     * assignment without a contract. The tick list of the dialog.
     *
     * @return list<string> slot ulids
     */
    public function remainingCandidateSlots(Wave $wave): array
    {
        if ($wave->campaign_id === null) {
            return [];
        }
        $states = [AssignmentStatus::Invited, AssignmentStatus::Countered, AssignmentStatus::Accepted, AssignmentStatus::Contracted];

        $slots = WaveCreator::query()->where('wave_id', $wave->id)->orderBy('id')->get()
            ->filter(function (WaveCreator $slot) use ($wave, $states): bool {
                $a = CampaignAssignment::query()->withoutGlobalScope(BelongsToAgencyScope::class)
                    ->where('agency_id', $wave->agency_id)->where('campaign_id', $wave->campaign_id)->where('creator_id', $slot->creator_id)
                    ->orderByDesc('id')->first();

                return $a !== null && in_array($a->status, $states, true) && $a->contract_id === null;
            })
            ->map(static fn (WaveCreator $slot): string => $slot->ulid)->values()->all();

        return array_values($slots);
    }

    /**
     * Of the remaining candidates, the ones whose card is already in Filming or later: "not selected" is refused for them, so the
     * dialog shows them switched off with the reason instead of offering them.
     *
     * @param  list<string>  $slotUlids
     * @return list<string>
     */
    public function inWorkSlots(Wave $wave, array $slotUlids): array
    {
        $out = [];
        foreach (WaveCreator::query()->where('wave_id', $wave->id)->whereIn('ulid', $slotUlids)->orderBy('id')->get() as $slot) {
            $stage = WaveCreatorBoardRules::stageOf($wave, $slot);
            if ($stage !== null && in_array($stage, self::IN_WORK_STAGES, true)) {
                $out[] = $slot->ulid;
            }
        }

        return $out;
    }

    /** Plain text, trimmed, at most 500 characters (counted in characters, not bytes); an empty note is no note. */
    public static function cleanNote(?string $note): ?string
    {
        $clean = StrategyText::clean($note);

        return $clean === null || $clean === '' ? null : $clean;
    }

    private function lockedAssignment(Wave $locked, Campaign $campaign, WaveCreator $slot): CampaignAssignment
    {
        $assignment = CampaignAssignment::query()->withoutGlobalScope(BelongsToAgencyScope::class)
            ->where('agency_id', $locked->agency_id)->where('campaign_id', $campaign->id)->where('creator_id', $slot->creator_id)
            ->orderByDesc('id')->lockForUpdate()->first();

        if ($assignment !== null) {
            return $assignment;
        }
        $pending = CampaignApplication::query()->withoutGlobalScope(BelongsToAgencyScope::class)
            ->where('agency_id', $locked->agency_id)->where('campaign_id', $campaign->id)->where('creator_id', $slot->creator_id)->where('status', 'pending')->exists();

        throw new NotSelectedRefused(
            $pending ? NotSelectedRefused::PENDING_APPLICATION : NotSelectedRefused::NO_ASSIGNMENT,
            $pending ? 'A pending application is decided with Accept or Reject, not with "not selected".' : 'This creator has no assignment on the campaign.',
        );
    }

    private function assertAllowed(Wave $locked, WaveCreator $slot, Campaign $campaign, CampaignAssignment $assignment, bool $confirmApproved): void
    {
        $allowed = [AssignmentStatus::Invited, AssignmentStatus::Countered, AssignmentStatus::Accepted, AssignmentStatus::Contracted];
        $stage = WaveCreatorBoardRules::stageOf($locked, $slot);
        if ($stage !== null && in_array($stage, self::IN_WORK_STAGES, true)) {
            throw new NotSelectedRefused(NotSelectedRefused::IN_WORK, 'The creator is already working: a card in Filming or later is not ended with "not selected".');
        }
        if (! in_array($assignment->status, $allowed, true)) {
            throw new NotSelectedRefused(NotSelectedRefused::WRONG_STATE, 'This creator\'s assignment is not at a stage where "not selected" applies.');
        }
        if ($assignment->contract_id !== null) {
            throw new NotSelectedRefused(NotSelectedRefused::CONTRACT_ATTACHED, 'A contract is attached to this assignment.');
        }
        $latest = ClientAnswers::creatorNewest($slot->id);
        if ($latest !== null && $latest->status === CreatorDecisionStatus::Approved && ! $confirmApproved) {
            throw new NotSelectedRefused(NotSelectedRefused::NEEDS_CONFIRMATION, 'The client approved this creator: confirm to end it anyway.');
        }
    }
}
