<?php

declare(strict_types=1);

namespace App\Modules\Portal\Questionnaire\Services;

use App\Modules\Portal\Questionnaire\ClientFileLimits;
use App\Modules\Portal\Questionnaire\Models\BrandQuestionnaireUpload;
use App\Modules\Strategy\Footage\FootageStorage;
use App\Modules\Strategy\Footage\FootageStorageFailed;
use Illuminate\Support\Carbon;

/**
 * PL-6X.1: leaves nothing behind after Client file uploads from the portal. Each row is claimed by a conditional update:
 *
 *   1  an upload with no activity for two days, or that never got an id from the store, is aborted at the store and closed;
 *   2  an upload stuck in `completing` for a minute goes back to `uploading` (the person's retry, or rule 1, ends it);
 *   3  a closed (`aborted`) row that still holds a store upload id is aborted and its object deleted again.
 */
final class QuestionnaireUploadSweeper
{
    public function __construct(private readonly FootageStorage $storage) {}

    /**
     * @return array{abandoned: int, reopened: int, purged: int, purge_failed: int}
     */
    public function run(bool $dryRun = false, int $limit = 200): array
    {
        $out = ['abandoned' => 0, 'reopened' => 0, 'purged' => 0, 'purge_failed' => 0];
        $now = Carbon::now();

        $idle = BrandQuestionnaireUpload::query()->withoutGlobalScopes()->where('status', BrandQuestionnaireUpload::UPLOADING)
            ->where(static fn ($q) => $q->where('expires_at', '<', $now)->orWhere(static fn ($q2) => $q2->whereNull('s3_upload_id')->where('started_at', '<', $now->copy()->subMinutes(30))))
            ->orderBy('id')->limit($limit)->get();
        foreach ($idle as $row) {
            $out['abandoned']++;
            if (! $dryRun) {
                BrandQuestionnaireUpload::query()->withoutGlobalScopes()->whereKey($row->id)->where('status', BrandQuestionnaireUpload::UPLOADING)->update(['status' => BrandQuestionnaireUpload::ABORTED]);
            }
        }

        $stuck = BrandQuestionnaireUpload::query()->withoutGlobalScopes()->where('status', BrandQuestionnaireUpload::COMPLETING)
            ->where('last_activity_at', '<', $now->copy()->subSeconds(ClientFileLimits::STUCK_SECONDS))->orderBy('id')->limit($limit)->get();
        foreach ($stuck as $row) {
            $out['reopened']++;
            if (! $dryRun) {
                BrandQuestionnaireUpload::query()->withoutGlobalScopes()->whereKey($row->id)->where('status', BrandQuestionnaireUpload::COMPLETING)
                    ->where('last_activity_at', '<', $now->copy()->subSeconds(ClientFileLimits::STUCK_SECONDS))
                    ->update(['status' => BrandQuestionnaireUpload::UPLOADING, 'last_activity_at' => Carbon::now(), 'expires_at' => Carbon::now()->addDays(ClientFileLimits::IDLE_DAYS)]);
            }
        }

        $due = BrandQuestionnaireUpload::query()->withoutGlobalScopes()->where('status', BrandQuestionnaireUpload::ABORTED)->whereNotNull('s3_upload_id')->orderBy('id')->limit($limit)->get();
        foreach ($due as $row) {
            if ($dryRun) {
                $out['purged']++;

                continue;
            }
            try {
                $this->storage->abort($row->object_key, (string) $row->s3_upload_id);
                $this->storage->delete($row->object_key);
            } catch (FootageStorageFailed) {
                $out['purge_failed']++;

                continue;
            }
            BrandQuestionnaireUpload::query()->withoutGlobalScopes()->whereKey($row->id)->update(['s3_upload_id' => null]);
            $out['purged']++;
        }

        return $out;
    }
}
