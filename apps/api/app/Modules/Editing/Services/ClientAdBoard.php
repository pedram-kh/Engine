<?php

declare(strict_types=1);

namespace App\Modules\Editing\Services;

use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Facades\Audit;
use App\Modules\Editing\Models\ClientAdBatch;
use App\Modules\Editing\Models\ClientAdBatchItem;
use App\Modules\Editing\Models\EditingAd;
use App\Modules\Editing\Models\EditingJob;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Models\HandoffBrief;
use App\Modules\Strategy\Models\WaveCreator;
use App\Modules\Strategy\Services\WaveCreatorBoardRules;
use App\Modules\Waves\Models\Wave;
use Illuminate\Support\Facades\DB;

/**
 * PL-8 Part 2 (plan §10): which creator cards a client-review step moves. The moves themselves are {@see WaveCreatorBoardRules} (the one
 * place a creator step moves a card, by rule, with a movement row). Every function runs with the WAVE row locked by the caller (lock
 * order: wave, batch, submission, card, job, ...). Only PL-8 Part 2 code calls these, and that code runs only with
 * `client_ad_review_enabled` on.
 */
final class ClientAdBoard
{
    /**
     * Sent or sent again: each creator's card In edits → Client review. A card elsewhere stays; the agency is told (audit row now, the
     * bell after commit).
     *
     * @param  iterable<EditingJob>  $jobs
     */
    public static function sent(Wave $locked, iterable $jobs, ClientAdBatch $batch, ?User $actor): void
    {
        foreach (self::slots($jobs) as $slot) {
            $r = WaveCreatorBoardRules::toClientReview($locked, $slot, $actor);
            if ($r['card_not_moved'] === null) {
                continue;
            }
            Audit::log(
                action: AuditAction::ClientAdBatchCardNotMoved,
                actor: $actor,
                subject: $batch,
                metadata: ['batch_id' => $batch->id, 'wave_id' => $locked->id, 'wave_creator' => $slot->ulid, 'cause' => $r['card_not_moved']],
                agencyId: $batch->agency_id,
            );
            $batchId = $batch->id;
            $slotUlid = $slot->ulid;
            DB::afterCommit(static fn () => app(ClientAdNotifier::class)->cardNotMoved($batchId, $slotUlid));
        }
    }

    /** @param  iterable<EditingJob>  $jobs  the jobs whose client feedback went to the editor */
    public static function forwarded(Wave $locked, iterable $jobs, ?User $actor): void
    {
        foreach (self::slots($jobs) as $slot) {
            WaveCreatorBoardRules::clientFeedbackToEdits($locked, $slot, $actor);
        }
    }

    /**
     * After a Submit: a creator whose every job has every live ad client-approved goes Client review → Approved.
     *
     * @param  iterable<EditingJob>  $jobs  the jobs of the submitted sending
     */
    public static function approvedCheck(Wave $locked, iterable $jobs, ?User $actor): void
    {
        foreach (self::slots($jobs) as $slot) {
            $briefs = HandoffBrief::query()->withoutGlobalScopes()->where('wave_creator_id', $slot->id)->pluck('id')->all();
            $jobIds = EditingJob::query()->withoutGlobalScopes()->where('wave_id', $locked->id)->whereIn('brief_id', $briefs)->pluck('id')->all();
            $ads = array_values(EditingAd::query()->withoutGlobalScopes()->whereIn('job_id', $jobIds)->where('state', '!=', EditingAd::RETIRED)->pluck('id')->map(static fn ($i): int => (int) $i)->all());
            if ($ads !== [] && count(ClientAdApprovals::approvedAds($ads)) === count($ads)) {
                WaveCreatorBoardRules::clientApproved($locked, $slot, $actor);
            }
        }
    }

    /** Withdrawn: a creator with no other batch still with the client goes back from Client review to In edits. */
    public static function withdrawn(Wave $locked, ClientAdBatch $batch, ?User $actor): void
    {
        $jobIds = ClientAdBatchItem::query()->withoutGlobalScopes()->where('batch_id', $batch->id)->pluck('job_id')->unique()->all();
        $jobs = EditingJob::query()->withoutGlobalScopes()->whereIn('id', $jobIds)->get();
        foreach (self::slots($jobs) as $slot) {
            $briefs = HandoffBrief::query()->withoutGlobalScopes()->where('wave_creator_id', $slot->id)->pluck('id')->all();
            $slotJobs = EditingJob::query()->withoutGlobalScopes()->where('wave_id', $locked->id)->whereIn('brief_id', $briefs)->pluck('id')->all();
            $stillOut = ClientAdBatchItem::query()->withoutGlobalScopes()->whereIn('client_ad_batch_items.job_id', $slotJobs)->whereNull('client_ad_batch_items.superseded_at')
                ->join('client_ad_batches', 'client_ad_batches.id', '=', 'client_ad_batch_items.batch_id')
                ->where('client_ad_batches.state', ClientAdBatch::SENT)->where('client_ad_batches.id', '!=', $batch->id)->exists();
            if (! $stillOut) {
                WaveCreatorBoardRules::backFromClientReview($locked, $slot, $actor);
            }
        }
    }

    /**
     * The wave slots of these jobs, once each, in id order.
     *
     * @param  iterable<EditingJob>  $jobs
     * @return list<WaveCreator>
     */
    private static function slots(iterable $jobs): array
    {
        $briefIds = [];
        foreach ($jobs as $j) {
            $briefIds[$j->brief_id] = true;
        }
        $slotIds = HandoffBrief::query()->withoutGlobalScopes()->whereIn('id', array_keys($briefIds))->pluck('wave_creator_id')->unique()->all();

        return array_values(WaveCreator::query()->withoutGlobalScopes()->whereIn('id', $slotIds)->orderBy('id')->get()->all());
    }
}
