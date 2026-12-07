<?php

declare(strict_types=1);

namespace App\Modules\Portal\Services;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Facades\Audit;
use App\Modules\Brands\Models\Brand;
use App\Modules\Identity\Models\User;
use App\Modules\Portal\Events\FileRequested;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Models\FileRequest;
use App\Modules\Portal\Questionnaire\ClientFileLimits;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * PL-6X.2 file requests (rulings 3, 10, 11 of 2026-12-06): an agency user (admin or manager) asks the brand's people for a file with a short title.
 * The request is shown to them until a file is uploaded against it (it becomes `fulfilled` when the FIRST file is kept, once, under the request's row
 * lock) or the agency withdraws it. A fulfilled request still takes more files for 14 days (walk ruling A4); a withdrawn one takes nothing. A request
 * NEVER reopens: not when its file is deleted, not when it is withdrawn; the agency makes a new one.
 *
 * Creating takes the brand row lock (so the open and the per-day caps are exact); withdrawing and fulfilling take the REQUEST row lock, so a
 * withdraw and an upload that races it have exactly one winner. The title is typed by the agency: it goes in no mail, audit row or notification.
 */
final class FileRequestService
{
    public const TITLE_MAX = 120;

    /** @throws ClientAccessViolation */
    public function create(Agency $agency, Brand $brand, User $actor, string $title): FileRequest
    {
        $title = trim((string) preg_replace('/[\x00-\x1F\x7F\s]+/u', ' ', $title));
        if ($title === '' || mb_strlen($title) > self::TITLE_MAX) {
            throw new ClientAccessViolation(Response::HTTP_UNPROCESSABLE_ENTITY, 'request_invalid', 'Give the file a short title (up to 120 characters).');
        }

        return DB::transaction(function () use ($agency, $brand, $actor, $title): FileRequest {
            $locked = Brand::withTrashed()->whereKey($brand->id)->lockForUpdate()->first();
            if ($locked === null || $locked->trashed()) {
                throw new ClientAccessViolation(Response::HTTP_UNPROCESSABLE_ENTITY, 'brand_archived', 'This brand is archived.');
            }
            $people = ClientPerson::query()->withoutGlobalScopes()->where('brand_id', $brand->id)
                ->whereIn('status', [ClientPerson::STATUS_INVITED, ClientPerson::STATUS_ACTIVE])->count();
            if ($people === 0) {
                throw new ClientAccessViolation(Response::HTTP_UNPROCESSABLE_ENTITY, 'no_client_person', 'Nobody at this brand has access yet.');
            }
            $open = FileRequest::query()->withoutGlobalScopes()->where('brand_id', $brand->id)->where('status', FileRequest::OPEN)->count();
            if ($open >= (int) config('portal.requests.max_open')) {
                throw new ClientAccessViolation(Response::HTTP_UNPROCESSABLE_ENTITY, 'too_many_open_requests', 'There are already as many open requests as this brand can have. Withdraw one first.');
            }
            $today = FileRequest::query()->withoutGlobalScopes()->where('brand_id', $brand->id)->where('created_at', '>=', now()->subDay())->count();
            if ($today >= (int) config('portal.requests.max_per_day')) {
                throw new ClientAccessViolation(Response::HTTP_TOO_MANY_REQUESTS, 'too_many_requests_today', 'Too many requests today. Try again tomorrow.');
            }

            $request = FileRequest::query()->create([
                'agency_id' => $agency->id,
                'brand_id' => $brand->id,
                'title' => $title,
                'status' => FileRequest::OPEN,
                'requested_by_user_id' => $actor->id,
            ]);
            Audit::log(
                action: AuditAction::FileRequestCreated,
                actor: $actor,
                subject: $request,
                // Literal keys on purpose: ids only, never the title.
                after: ['file_request' => $request->ulid, 'brand' => $brand->ulid],
            );
            DB::afterCommit(static fn () => event(new FileRequested($request->id)));

            return $request;
        });
    }

    /** @throws ClientAccessViolation */
    public function withdraw(Agency $agency, Brand $brand, User $actor, FileRequest $request): FileRequest
    {
        return DB::transaction(function () use ($brand, $actor, $request): FileRequest {
            $fresh = FileRequest::query()->withoutGlobalScopes()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            if ($fresh->status !== FileRequest::OPEN) {
                throw new ClientAccessViolation(Response::HTTP_UNPROCESSABLE_ENTITY, 'request_not_open', 'That request is already '.$fresh->status.'.');
            }
            $fresh->forceFill(['status' => FileRequest::WITHDRAWN, 'withdrawn_at' => now(), 'withdrawn_by_user_id' => $actor->id])->save();
            Audit::log(
                action: AuditAction::FileRequestWithdrawn,
                actor: $actor,
                subject: $fresh,
                after: ['file_request' => $fresh->ulid, 'brand' => $brand->ulid],
            );

            return $fresh;
        });
    }

    /**
     * Inside the caller's transaction: a file has just been kept for this request (the request row is locked first, so a withdraw racing it has
     * exactly one winner for the state). Open: it becomes fulfilled by THIS file, once (`first` is true for the one call that did it). Fulfilled:
     * the file is simply one more for the request (`first` false: the fulfilment is not told again). Withdrawn or not of this brand: nothing is
     * linked, null (the file is kept unlinked by the caller).
     *
     * @return array{request: FileRequest, first: bool}|null
     */
    public function answer(int $requestId, int $brandId, ClientPerson $person, string $fileUlid, string $brandUlid): ?array
    {
        $request = FileRequest::query()->withoutGlobalScopes()->whereKey($requestId)->where('brand_id', $brandId)->lockForUpdate()->first();
        if ($request === null || ! in_array($request->status, [FileRequest::OPEN, FileRequest::FULFILLED], true)) {
            return null;
        }
        if ($request->status === FileRequest::FULFILLED) {
            return ['request' => $request, 'first' => false];
        }
        $request->forceFill(['status' => FileRequest::FULFILLED, 'fulfilled_at' => now()])->save();
        Audit::log(
            action: AuditAction::FileRequestFulfilled,
            actor: $person,
            actorType: 'client_person',
            subject: $request,
            agencyId: $request->agency_id,
            metadata: ['file_request' => $request->ulid, 'file' => $fileUlid, 'brand' => $brandUlid],
        );

        return ['request' => $request, 'first' => true];
    }

    /** Whether a client person may still add a file to this request (it is open, or was fulfilled within the last {@see ClientFileLimits::FULFILLED_DAYS} days). */
    public static function acceptsFiles(FileRequest $request): bool
    {
        return $request->status === FileRequest::OPEN
            || ($request->status === FileRequest::FULFILLED && $request->fulfilled_at !== null && $request->fulfilled_at->greaterThan(now()->subDays(ClientFileLimits::FULFILLED_DAYS)));
    }

    /** @return Collection<int, FileRequest> requests fulfilled within the last 14 days, newest fulfilment first: each still takes "Add another file" */
    public function fulfilledFor(int $brandId): Collection
    {
        return FileRequest::query()->withoutGlobalScopes()->where('brand_id', $brandId)->where('status', FileRequest::FULFILLED)
            ->where('fulfilled_at', '>', now()->subDays(ClientFileLimits::FULFILLED_DAYS))->orderByDesc('fulfilled_at')->get();
    }

    /** @return Collection<int, FileRequest> the requests a client person sees: the open ones of their own brand, oldest first */
    public function openFor(int $brandId): Collection
    {
        return FileRequest::query()->withoutGlobalScopes()->where('brand_id', $brandId)->where('status', FileRequest::OPEN)->orderBy('id')->get();
    }

    /** What a client person sees of an open request: its ulid, title and date. No agency user, no state. @return array<string, mixed> */
    public static function presentForClient(FileRequest $r): array
    {
        return ['id' => $r->ulid, 'title' => $r->title, 'requested_at' => $r->created_at->toIso8601String()];
    }

    /** What the Files page's "Fulfilled" group shows of a request: the open shape plus when it was fulfilled. @return array<string, mixed> */
    public static function presentFulfilledForClient(FileRequest $r): array
    {
        return self::presentForClient($r) + ['fulfilled_at' => $r->fulfilled_at?->toIso8601String()];
    }
}
