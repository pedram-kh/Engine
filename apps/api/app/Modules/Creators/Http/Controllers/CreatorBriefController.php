<?php

declare(strict_types=1);

namespace App\Modules\Creators\Http\Controllers;

use App\Core\Errors\ErrorResponse;
use App\Modules\Creators\Models\Creator;
use App\Modules\Identity\Models\User;
use App\Modules\Portal\Http\PortalImageStream;
use App\Modules\Strategy\Features\HandoffEnabled;
use App\Modules\Strategy\Handoff\HandoffCreatorService;
use App\Modules\Strategy\Handoff\HandoffRefused;
use App\Modules\Strategy\Services\ScriptImageStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * PL-6.2: the creator reads, acknowledges and declines the brief she was sent. Under `creators/me/assignments/{a}/brief`.
 *
 * With the hand-off flag (or any flag before it) off every route here is a 404 `not_found`, before the body is read: a creator of a
 * normal installation learns that nothing exists. Ownership is structural (the brief is found through HER assignment). The tenancy
 * allow-list rows are in docs/security/tenancy.md; the walk tool names these routes with a reason (H8).
 */
final class CreatorBriefController
{
    public function __construct(private readonly HandoffCreatorService $service) {}

    public function show(Request $request, string $assignment): JsonResponse
    {
        return $this->guarded($request, fn ($creator, User $user): array => $this->service->view($creator, $assignment));
    }

    public function acknowledge(Request $request, string $assignment): JsonResponse
    {
        return $this->guarded($request, function ($creator, User $user) use ($assignment): array {
            $this->service->acknowledge($creator, $user, $assignment);

            return $this->service->view($creator, $assignment, markViewed: false);
        });
    }

    public function decline(Request $request, string $assignment): JsonResponse
    {
        $data = HandoffEnabled::prerequisites() && HandoffEnabled::active()
            ? Validator::make($request->all(), ['reason' => ['required', 'string', 'max:'.HandoffCreatorService::REASON_MAX]])->validate()
            : [];

        return $this->guarded($request, function ($creator, User $user) use ($assignment, $data): array {
            $this->service->decline($creator, $user, $assignment, isset($data['reason']) && is_string($data['reason']) ? $data['reason'] : null);

            return $this->service->view($creator, $assignment, markViewed: false);
        });
    }

    public function imageFile(Request $request, string $assignment, string $image): SymfonyResponse
    {
        return $this->image($request, $assignment, $image, false);
    }

    public function imageThumbnail(Request $request, string $assignment, string $image): SymfonyResponse
    {
        return $this->image($request, $assignment, $image, true);
    }

    private function image(Request $request, string $assignment, string $imageUlid, bool $thumbnail): SymfonyResponse
    {
        $creator = $this->open($request);
        if ($creator === null) {
            return ErrorResponse::single($request, Response::HTTP_NOT_FOUND, 'not_found', 'Not found.');
        }

        return PortalImageStream::image($this->service->image($creator, $assignment, $imageUlid), ScriptImageStorage::disk(), $thumbnail);
    }

    /**
     * @param  callable(Creator, User): array<string, mixed>  $act
     */
    private function guarded(Request $request, callable $act): JsonResponse
    {
        $creator = $this->open($request);
        if ($creator === null) {
            return ErrorResponse::single($request, Response::HTTP_NOT_FOUND, 'not_found', 'Not found.');
        }
        /** @var User $user */
        $user = $request->user();

        try {
            return response()->json(['data' => $act($creator, $user)]);
        } catch (HandoffRefused $e) {
            return ErrorResponse::single($request, $e->status, $e->errorCode, $e->getMessage(), meta: $e->meta);
        }
    }

    private function open(Request $request): ?Creator
    {
        if (! (HandoffEnabled::prerequisites() && HandoffEnabled::active())) {
            return null;
        }
        /** @var User $user */
        $user = $request->user();

        return $user->creator;
    }
}
