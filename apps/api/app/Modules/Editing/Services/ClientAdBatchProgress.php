<?php

declare(strict_types=1);

namespace App\Modules\Editing\Services;

use App\Modules\Editing\Models\ClientAdBatch;
use App\Modules\Editing\Models\ClientAdBatchItem;
use App\Modules\Editing\Models\ClientAdSubmission;
use App\Modules\Editing\Models\EditingAd;
use App\Modules\Editing\Models\EditingAdDecision;
use App\Modules\Editing\Models\EditingJob;
use Illuminate\Support\Collection;

/**
 * PL-8 walk rulings R.6.5 (F5) and R.6.10 (F10): where a batch stands, in one word that names the next action. Worked out from the rows
 * that exist (the batch, its current sending's submission, the ads and the jobs); nothing is stored.
 *
 * For the AGENCY ({@see forAgency()}), in this order:
 *   `withdrawn`, `approved` (the brand approved every ad that counts), `with_client` (the current sending has no Submit yet), then by the
 *   creators' jobs: `new_version` (one waits for the agency's review), `with_editor` (one is being changed), `send_again` (all approved by
 *   the agency and an ad is newer than the one the brand has), else `feedback` (the brand's changes are not with the editor yet).
 * For the BRAND ({@see forClient()}): `to_review`, `new_version` (sent again), `feedback_sent`, `approved`. The brand is never told what
 * happens between the agency and the editor.
 * Retired ads do not count (R.5.14).
 */
final class ClientAdBatchProgress
{
    public const string WITHDRAWN = 'withdrawn';

    public const string APPROVED = 'approved';

    public const string WITH_CLIENT = 'with_client';

    public const string FEEDBACK = 'feedback';

    public const string WITH_EDITOR = 'with_editor';

    public const string NEW_VERSION = 'new_version';

    public const string SEND_AGAIN = 'send_again';

    public const string TO_REVIEW = 'to_review';

    public const string FEEDBACK_SENT = 'feedback_sent';

    /**
     * @param  Collection<int, ClientAdBatch>  $batches
     * @return array<int, string> batch id => word
     */
    public static function forAgency(Collection $batches): array
    {
        [$items, $approved, $submitted] = self::facts($batches);
        $flat = $items->flatten();
        $jobs = EditingJob::query()->withoutGlobalScopes()->whereIn('id', $flat->pluck('job_id')->unique()->all())->pluck('state', 'id');
        $current = EditingAd::query()->withoutGlobalScopes()->whereIn('id', $flat->pluck('ad_id')->unique()->all())->pluck('current_version_id', 'id');
        $out = [];
        foreach ($batches as $b) {
            /** @var Collection<int, ClientAdBatchItem> $mine */
            $mine = $items->get($b->id) ?? collect();
            $states = $mine->pluck('job_id')->unique()->map(static fn (int $id): string => (string) ($jobs[$id] ?? ''))->all();
            $newer = $mine->contains(static fn (ClientAdBatchItem $i): bool => ($current[$i->ad_id] ?? null) !== null && (int) $current[$i->ad_id] !== $i->ad_version_id);
            $out[$b->id] = match (true) {
                $b->state === ClientAdBatch::WITHDRAWN => self::WITHDRAWN,
                isset($approved[$b->id]) => self::APPROVED,
                ! isset($submitted[$b->id]) => self::WITH_CLIENT,
                in_array(EditingJob::IN_REVIEW, $states, true) => self::NEW_VERSION,
                in_array(EditingJob::CHANGES_REQUESTED, $states, true) => self::WITH_EDITOR,
                $newer => self::SEND_AGAIN,
                default => self::FEEDBACK,
            };
        }

        return $out;
    }

    /**
     * @param  Collection<int, ClientAdBatch>  $batches  batches that passed the client's wall
     * @return array<int, string> batch id => word
     */
    public static function forClient(Collection $batches): array
    {
        [, $approved, $submitted] = self::facts($batches);
        $out = [];
        foreach ($batches as $b) {
            $out[$b->id] = match (true) {
                isset($approved[$b->id]) => self::APPROVED,
                isset($submitted[$b->id]) => self::FEEDBACK_SENT,
                $b->send_count > 1 => self::NEW_VERSION,
                default => self::TO_REVIEW,
            };
        }

        return $out;
    }

    /**
     * The counting live items per batch; the batches the brand approved whole; the batches whose current sending was submitted.
     *
     * @param  Collection<int, ClientAdBatch>  $batches
     * @return array{0: Collection<int, Collection<int, ClientAdBatchItem>>, 1: array<int, true>, 2: array<int, true>}
     */
    private static function facts(Collection $batches): array
    {
        $ids = $batches->pluck('id')->all();
        $live = ClientAdBatchItem::query()->withoutGlobalScopes()->whereIn('batch_id', $ids)->whereNull('superseded_at')->whereNotIn('ad_id', ClientAdWall::retiredAds())->get();
        $words = ClientAdApprovals::decisions($live);
        /** @var Collection<int, Collection<int, ClientAdBatchItem>> $items */
        $items = $live->groupBy('batch_id');
        $sent = ClientAdSubmission::query()->withoutGlobalScopes()->whereIn('batch_id', $ids)->get(['batch_id', 'send_number']);
        $approved = [];
        $submitted = [];
        foreach ($batches as $b) {
            $mine = $items->get($b->id);
            if ($mine !== null && $mine->every(static fn (ClientAdBatchItem $i): bool => ($words[$i->id] ?? null) === EditingAdDecision::APPROVED)) {
                $approved[$b->id] = true;
            }
            if ($sent->contains(static fn (ClientAdSubmission $s): bool => $s->batch_id === $b->id && $s->send_number === $b->send_count)) {
                $submitted[$b->id] = true;
            }
        }

        return [$items, $approved, $submitted];
    }
}
