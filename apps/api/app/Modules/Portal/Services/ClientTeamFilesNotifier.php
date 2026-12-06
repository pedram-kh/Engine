<?php

declare(strict_types=1);

namespace App\Modules\Portal\Services;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Brands\Models\Brand;
use App\Modules\Notifications\Enums\NotificationType;
use App\Modules\Notifications\Services\NotificationService;
use App\Modules\Portal\Models\FileRequest;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * PL-6X.2 ruling 8: what the agency is told, IN THE BELL ONLY, about the brand's Team and Files pages. No agency mail, never push.
 *
 * WHO: every admin and manager of the agency ({@see Agency::notifiableMembers()}); for a fulfilled request the agency user who asked, when that
 * user is still an admin or manager, else all of them. Each by their own in-app preference ({@see NotificationService::notify()}).
 * WHAT: a data bag of ids only (the brand's ulid, a client person's, a request's or a file's ulid): never a name, an address, a request title or
 * a file name. The text is built in the app from the type, as the questionnaire's is.
 * WHEN: a colleague added: always (bounded by the invitation limits). A file with no request: one row per recipient and brand per
 * {@see self::WINDOW_MINUTES} minutes, decided by an ATOMIC conditional update on `brand_client_activity_marks`, so two uploads in the same second
 * tell the agency once. A request answered: once per request (the caller is the one that changed the request's status under its row lock).
 *
 * Never throws: a failure here is logged with a class name and never fails the client's upload or invitation. The callers hand over after commit.
 */
final class ClientTeamFilesNotifier
{
    public const int WINDOW_MINUTES = 30;

    public const string KIND_FILE = 'file_uploaded';

    public function __construct(private readonly NotificationService $notifications) {}

    public function teamPersonAdded(int $brandId, string $personUlid): void
    {
        $this->guard(function () use ($brandId, $personUlid): void {
            [$brand, $agency] = $this->context($brandId);
            foreach ($agency->notifiableMembers() as $user) {
                $this->notifications->notify(recipient: $user, type: NotificationType::ClientTeamPersonAdded, data: ['brand_ulid' => $brand->ulid, 'person' => $personUlid]);
            }
        });
    }

    public function fileUploaded(int $brandId, string $fileUlid): void
    {
        $this->guard(function () use ($brandId, $fileUlid): void {
            [$brand, $agency] = $this->context($brandId);
            foreach ($agency->notifiableMembers() as $user) {
                if (! $this->claim($user->id, $brand->id)) {
                    continue;
                }
                $this->notifications->notify(recipient: $user, type: NotificationType::ClientFileUploaded, data: ['brand_ulid' => $brand->ulid, 'file' => $fileUlid]);
            }
        });
    }

    public function requestFulfilled(int $fileRequestId, string $fileUlid): void
    {
        $this->guard(function () use ($fileRequestId, $fileUlid): void {
            $request = FileRequest::query()->withoutGlobalScopes()->find($fileRequestId);
            if ($request === null) {
                return;
            }
            [$brand, $agency] = $this->context($request->brand_id);
            $members = $agency->notifiableMembers();
            $asker = $request->requested_by_user_id === null ? null : $members->firstWhere('id', $request->requested_by_user_id);
            foreach ($asker === null ? $members : collect([$asker]) as $user) {
                $this->notifications->notify(recipient: $user, type: NotificationType::FileRequestFulfilled, data: ['brand_ulid' => $brand->ulid, 'file_request' => $request->ulid, 'file' => $fileUlid]);
            }
        });
    }

    /**
     * True for the one caller that may tell this recipient now: the update is conditional on the mark being older than the window, so two uploads
     * in the same second cannot both pass; a first upload inserts the mark and the unique key makes the loser of a race read as "someone else tells".
     */
    private function claim(int $userId, int $brandId): bool
    {
        $now = now();
        $row = DB::table('brand_client_activity_marks')->where('user_id', $userId)->where('brand_id', $brandId)->where('kind', self::KIND_FILE);
        if ((clone $row)->where('last_notified_at', '<=', $now->copy()->subMinutes(self::WINDOW_MINUTES))->update(['last_notified_at' => $now, 'updated_at' => $now]) > 0) {
            return true;
        }
        if ((clone $row)->exists()) {
            return false;
        }
        try {
            DB::table('brand_client_activity_marks')->insert(['user_id' => $userId, 'brand_id' => $brandId, 'kind' => self::KIND_FILE, 'last_notified_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        } catch (QueryException) {
            return false;
        }

        return true;
    }

    /** @return array{0: Brand, 1: Agency} */
    private function context(int $brandId): array
    {
        $brand = Brand::withTrashed()->findOrFail($brandId);
        $agency = Agency::query()->findOrFail($brand->agency_id);

        return [$brand, $agency];
    }

    private function guard(callable $do): void
    {
        try {
            $do();
        } catch (Throwable $e) {
            Log::warning('portal.team_files_news.failed', ['exception' => $e::class]);
        }
    }
}
