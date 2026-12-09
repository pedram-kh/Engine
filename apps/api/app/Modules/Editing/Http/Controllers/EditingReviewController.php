<?php

declare(strict_types=1);

namespace App\Modules\Editing\Http\Controllers;

use App\Core\Errors\ErrorResponse;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Editing\Features\EditingEnabled;
use App\Modules\Editing\Services\EditingComments;
use App\Modules\Editing\Services\EditingRefused;
use App\Modules\Editing\Services\EditingReview;
use App\Modules\Editing\Services\EditingReviewReader;
use App\Modules\Identity\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;

/**
 * PL-7.3: the review player and the revision round (plan §2, 7.3 rows). The same order as every editing action: the flag first (off: 404
 * `not_found` before the body is read, no query of an editing table), then the service, which checks the role and finds the job, ad,
 * version or comment by ulid INSIDE the agency (anything else is the same 404).
 */
final class EditingReviewController
{
    public function __construct(
        private readonly EditingReviewReader $reader,
        private readonly EditingComments $comments,
        private readonly EditingReview $review,
    ) {}

    public function show(Request $request, Agency $agency, string $job): JsonResponse
    {
        return $this->run($request, function (User $u) use ($request, $agency, $job): array {
            $in = $this->validate($request, ['version' => ['nullable', 'string', 'max:26']]);

            return $this->reader->review($agency, $u, $job, isset($in['version']) ? (string) $in['version'] : null);
        });
    }

    public function revisions(Request $request, Agency $agency, string $job): JsonResponse
    {
        return $this->run($request, fn (User $u): array => $this->reader->revisions($agency, $u, $job));
    }

    public function comments(Request $request, Agency $agency, string $version): JsonResponse
    {
        return $this->run($request, fn (User $u): array => $this->comments->list($agency, $u, $version));
    }

    public function addComment(Request $request, Agency $agency, string $version): JsonResponse
    {
        return $this->run($request, function (User $u) use ($request, $agency, $version): array {
            $in = $this->validate($request, [
                'request_id' => ['required', 'string', 'min:8', 'max:64'],
                'at_ms' => ['required', 'integer'],
                'body' => ['required', 'string', 'max:20000'],
                'drawing' => ['nullable'],
            ]);

            return $this->comments->create($agency, $u, $version, (int) $in['at_ms'], (string) $in['body'], $in['drawing'] ?? null, (string) $in['request_id']);
        }, Response::HTTP_CREATED);
    }

    /** PL-7.3 walk C1: a reply under a comment (text only). */
    public function reply(Request $request, Agency $agency, string $comment): JsonResponse
    {
        return $this->run($request, function (User $u) use ($request, $agency, $comment): array {
            $in = $this->validate($request, ['request_id' => ['required', 'string', 'min:8', 'max:64'], 'body' => ['required', 'string', 'max:20000']]);

            return $this->comments->reply($agency, $u, $comment, (string) $in['body'], (string) $in['request_id']);
        }, Response::HTTP_CREATED);
    }

    public function editComment(Request $request, Agency $agency, string $comment): JsonResponse
    {
        return $this->run($request, function (User $u) use ($request, $agency, $comment): array {
            $in = $this->validate($request, ['body' => ['required', 'string', 'max:20000'], 'drawing' => ['nullable']]);

            return $this->comments->edit($agency, $u, $comment, (string) $in['body'], $in['drawing'] ?? null);
        });
    }

    public function removeComment(Request $request, Agency $agency, string $comment): JsonResponse
    {
        return $this->run($request, function (User $u) use ($agency, $comment): array {
            $this->comments->remove($agency, $u, $comment);

            return ['removed' => true];
        });
    }

    public function done(Request $request, Agency $agency, string $comment): JsonResponse
    {
        return $this->run($request, fn (User $u): array => $this->comments->tick($agency, $u, $comment, true));
    }

    public function undone(Request $request, Agency $agency, string $comment): JsonResponse
    {
        return $this->run($request, fn (User $u): array => $this->comments->tick($agency, $u, $comment, false));
    }

    public function approve(Request $request, Agency $agency, string $ad): JsonResponse
    {
        return $this->run($request, function (User $u) use ($request, $agency, $ad): array {
            $in = $this->validate($request, ['version' => ['required', 'string', 'max:26']]);
            $job = $this->review->approve($agency, $u, $ad, (string) $in['version']);

            return $this->reader->review($agency, $u, $job->ulid);
        });
    }

    public function changes(Request $request, Agency $agency, string $ad): JsonResponse
    {
        return $this->run($request, function (User $u) use ($request, $agency, $ad): array {
            $in = $this->validate($request, ['version' => ['required', 'string', 'max:26'], 'note' => ['nullable', 'string', 'max:20000']]);
            $job = $this->review->changes($agency, $u, $ad, (string) $in['version'], isset($in['note']) ? (string) $in['note'] : null);

            return $this->reader->review($agency, $u, $job->ulid);
        });
    }

    public function resubmit(Request $request, Agency $agency, string $job): JsonResponse
    {
        return $this->run($request, function (User $u) use ($agency, $job): array {
            $done = $this->review->resubmit($agency, $u, $job);

            return $this->reader->revisions($agency, $u, $done->ulid);
        });
    }

    /**
     * @param  array<string, mixed>  $rules
     * @return array<string, mixed>
     */
    private function validate(Request $request, array $rules): array
    {
        return Validator::make($request->all(), $rules)->validate();
    }

    /** @param  callable(User): array<mixed>  $act */
    private function run(Request $request, callable $act, int $status = Response::HTTP_OK): JsonResponse
    {
        if (! EditingEnabled::active()) {
            return ErrorResponse::single($request, Response::HTTP_NOT_FOUND, 'not_found', 'Not found.');
        }
        /** @var User $user */
        $user = $request->user();
        try {
            return response()->json(['data' => $act($user)], $status);
        } catch (EditingRefused $e) {
            return ErrorResponse::single($request, $e->status, $e->errorCode, $e->getMessage(), meta: $e->meta);
        }
    }
}
