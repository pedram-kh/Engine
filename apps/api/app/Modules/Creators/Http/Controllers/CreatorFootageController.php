<?php

declare(strict_types=1);

namespace App\Modules\Creators\Http\Controllers;

use App\Core\Errors\ErrorResponse;
use App\Modules\Creators\Models\Creator;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Features\HandoffEnabled;
use App\Modules\Strategy\Footage\FootageCreatorService;
use App\Modules\Strategy\Footage\FootageExtras;
use App\Modules\Strategy\Footage\FootageLimits;
use App\Modules\Strategy\Footage\FootageRefused;
use App\Modules\Strategy\Footage\FootageSubmitService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;

/**
 * PL-6.3: the creator's footage, under `creators/me/assignments/{a}/footage`. Flag off (or any flag before it): every route is a 404
 * `not_found`, before the body is read. Ownership is structural (through HER assignment: another creator's ulid is a 404). A link
 * is only ever a presigned part URL for her own open upload; she is never given a link to read a clip back.
 */
final class CreatorFootageController
{
    public function __construct(private readonly FootageCreatorService $service, private readonly FootageSubmitService $submit, private readonly FootageExtras $extras) {}

    public function show(Request $request, string $assignment): JsonResponse
    {
        return $this->guarded($request, fn (Creator $c, User $u): array => $this->service->view($c, $assignment));
    }

    public function start(Request $request, string $assignment, string $slot): JsonResponse
    {
        if (! $this->flagOn()) {
            return $this->notFound($request);
        }
        $data = Validator::make($request->all(), [
            'size' => ['required', 'integer', 'min:0'],
            'filename' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'mime' => ['sometimes', 'nullable', 'string', 'max:255'],
            'last_modified' => ['sometimes', 'nullable', 'integer', 'min:0'],
        ])->validate();

        return $this->guarded($request, fn (Creator $c, User $u): array => $this->service->start($c, $u, $assignment, $slot, ['size' => (int) $data['size'], 'filename' => isset($data['filename']) ? (string) $data['filename'] : null, 'mime' => isset($data['mime']) ? (string) $data['mime'] : null, 'last_modified' => isset($data['last_modified']) ? (int) $data['last_modified'] : null]), Response::HTTP_CREATED);
    }

    public function parts(Request $request, string $assignment, string $clip): JsonResponse
    {
        if (! $this->flagOn()) {
            return $this->notFound($request);
        }
        $data = Validator::make($request->all(), [
            'numbers' => ['required', 'array', 'min:1', 'max:'.FootageLimits::SIGN_BATCH],
            'numbers.*' => ['integer', 'min:1', 'max:'.FootageLimits::MAX_PARTS],
        ])->validate();
        /** @var list<int> $numbers */
        $numbers = array_map('intval', array_values($data['numbers']));

        return $this->guarded($request, fn (Creator $c, User $u): array => $this->service->signParts($c, $assignment, $clip, $numbers));
    }

    public function resume(Request $request, string $assignment, string $clip): JsonResponse
    {
        return $this->guarded($request, fn (Creator $c, User $u): array => $this->service->resume($c, $assignment, $clip));
    }

    public function complete(Request $request, string $assignment, string $clip): JsonResponse
    {
        return $this->guarded($request, fn (Creator $c, User $u): array => $this->service->complete($c, $u, $assignment, $clip));
    }

    public function abort(Request $request, string $assignment, string $clip): JsonResponse|Response
    {
        $r = $this->guarded($request, function (Creator $c, User $u) use ($assignment, $clip): array {
            $this->service->abort($c, $assignment, $clip);

            return [];
        });

        return $r->getStatusCode() === Response::HTTP_OK ? response()->noContent() : $r;
    }

    public function say(Request $request, string $assignment, string $slot): JsonResponse
    {
        if (! $this->flagOn()) {
            return $this->notFound($request);
        }
        $data = Validator::make($request->all(), ['text' => ['present', 'nullable', 'string', 'max:20000']])->validate();

        return $this->guarded($request, fn (Creator $c, User $u): array => $this->service->say($c, $assignment, $slot, isset($data['text']) ? (string) $data['text'] : null));
    }

    public function submit(Request $request, string $assignment): JsonResponse
    {
        if (! $this->flagOn()) {
            return $this->notFound($request);
        }
        $data = Validator::make($request->all(), ['broll_acknowledged' => ['sometimes', 'boolean']])->validate();

        return $this->guarded($request, fn (Creator $c, User $u): array => $this->submit->submit($c, $u, $assignment, (bool) ($data['broll_acknowledged'] ?? false)));
    }

    // PL-6X.1: the extra files of a script. Same flag, same guard, same fixed 404.

    public function startExtra(Request $request, string $assignment, string $script): JsonResponse
    {
        if (! $this->flagOn()) {
            return $this->notFound($request);
        }
        $data = Validator::make($request->all(), [
            'size' => ['required', 'integer', 'min:0'],
            'filename' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'mime' => ['sometimes', 'nullable', 'string', 'max:255'],
            'note' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ])->validate();

        return $this->guarded($request, fn (Creator $c, User $u): array => $this->extras->start($c, $u, $assignment, $script, ['size' => (int) $data['size'], 'filename' => isset($data['filename']) ? (string) $data['filename'] : null, 'mime' => isset($data['mime']) ? (string) $data['mime'] : null, 'note' => isset($data['note']) ? (string) $data['note'] : null]), Response::HTTP_CREATED);
    }

    public function extraParts(Request $request, string $assignment, string $extra): JsonResponse
    {
        if (! $this->flagOn()) {
            return $this->notFound($request);
        }
        $data = Validator::make($request->all(), [
            'numbers' => ['required', 'array', 'min:1', 'max:'.FootageLimits::SIGN_BATCH],
            'numbers.*' => ['integer', 'min:1', 'max:'.FootageLimits::MAX_PARTS],
        ])->validate();
        /** @var list<int> $numbers */
        $numbers = array_map('intval', array_values($data['numbers']));

        return $this->guarded($request, fn (Creator $c, User $u): array => $this->extras->signParts($c, $assignment, $extra, $numbers));
    }

    public function extraResume(Request $request, string $assignment, string $extra): JsonResponse
    {
        return $this->guarded($request, fn (Creator $c, User $u): array => $this->extras->resume($c, $assignment, $extra));
    }

    public function extraComplete(Request $request, string $assignment, string $extra): JsonResponse
    {
        return $this->guarded($request, fn (Creator $c, User $u): array => $this->extras->complete($c, $u, $assignment, $extra));
    }

    public function extraNote(Request $request, string $assignment, string $extra): JsonResponse
    {
        if (! $this->flagOn()) {
            return $this->notFound($request);
        }
        $data = Validator::make($request->all(), ['note' => ['present', 'nullable', 'string', 'max:5000']])->validate();

        return $this->guarded($request, fn (Creator $c, User $u): array => $this->extras->setNote($c, $assignment, $extra, isset($data['note']) ? (string) $data['note'] : null));
    }

    public function extraRemove(Request $request, string $assignment, string $extra): JsonResponse|Response
    {
        $r = $this->guarded($request, function (Creator $c, User $u) use ($assignment, $extra): array {
            $this->extras->remove($c, $u, $assignment, $extra);

            return [];
        });

        return $r->getStatusCode() === Response::HTTP_OK ? response()->noContent() : $r;
    }

    /**
     * @param  callable(Creator, User): array<string, mixed>  $act
     */
    private function guarded(Request $request, callable $act, int $status = Response::HTTP_OK): JsonResponse
    {
        if (! $this->flagOn()) {
            return $this->notFound($request);
        }
        /** @var User $user */
        $user = $request->user();
        $creator = $user->creator;
        if ($creator === null) {
            return $this->notFound($request);
        }

        try {
            return response()->json(['data' => $act($creator, $user)], $status);
        } catch (FootageRefused $e) {
            return ErrorResponse::single($request, $e->status, $e->errorCode, $e->getMessage(), meta: $e->meta);
        }
    }

    private function flagOn(): bool
    {
        return HandoffEnabled::prerequisites() && HandoffEnabled::active();
    }

    private function notFound(Request $request): JsonResponse
    {
        return ErrorResponse::single($request, Response::HTTP_NOT_FOUND, 'not_found', 'Not found.');
    }
}
