<?php

declare(strict_types=1);

namespace App\Modules\Editing\Http\Controllers;

use App\Core\Errors\ErrorResponse;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Editing\Features\EditingEnabled;
use App\Modules\Editing\Services\EditingAdReader;
use App\Modules\Editing\Services\EditingAdUploads;
use App\Modules\Editing\Services\EditingRefused;
use App\Modules\Identity\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;

/**
 * PL-7.2: final ads (plan §2, 7.2 rows). The same order as every editing action: the flag first (off: 404 `not_found` before the body
 * is read, no query of an editing table), then the service, which checks the role and finds the job, ad or version by ulid INSIDE the
 * agency (anything else is the same 404).
 */
final class EditingAdsController
{
    public function __construct(private readonly EditingAdReader $reader, private readonly EditingAdUploads $uploads) {}

    public function page(Request $request, Agency $agency, string $job): JsonResponse
    {
        return $this->run($request, fn (User $u): array => $this->reader->page($agency, $u, $job));
    }

    public function start(Request $request, Agency $agency, string $ad): JsonResponse
    {
        return $this->run($request, function (User $u) use ($request, $agency, $ad): array {
            $in = $this->validate($request, [
                'size' => ['required', 'integer', 'min:0'], 'filename' => ['present', 'nullable', 'string', 'max:1000'], 'mime' => ['present', 'nullable', 'string', 'max:255'],
                'last_modified' => ['nullable', 'integer', 'min:0'],
            ]);

            return $this->uploads->start($agency, $u, $ad, (int) $in['size'], isset($in['filename']) ? (string) $in['filename'] : null, isset($in['mime']) ? (string) $in['mime'] : null, isset($in['last_modified']) ? (int) $in['last_modified'] : null);
        }, Response::HTTP_CREATED);
    }

    public function parts(Request $request, Agency $agency, string $upload): JsonResponse
    {
        return $this->run($request, function (User $u) use ($request, $agency, $upload): array {
            $in = $this->validate($request, ['parts' => ['required', 'array', 'min:1'], 'parts.*' => ['required', 'integer']]);

            return $this->uploads->signParts($agency, $u, $upload, array_values(array_map('intval', (array) $in['parts'])));
        });
    }

    public function resume(Request $request, Agency $agency, string $upload): JsonResponse
    {
        return $this->run($request, fn (User $u): array => $this->uploads->resume($agency, $u, $upload));
    }

    public function complete(Request $request, Agency $agency, string $upload): JsonResponse
    {
        return $this->run($request, function (User $u) use ($request, $agency, $upload): array {
            // What the editor's browser read from the file: information only. Out-of-range values are dropped, never refused.
            $in = $this->validate($request, ['reported_width' => ['nullable', 'integer'], 'reported_height' => ['nullable', 'integer'], 'reported_duration_ms' => ['nullable', 'integer']]);

            return $this->uploads->complete($agency, $u, $upload, [
                'width' => isset($in['reported_width']) ? (int) $in['reported_width'] : null,
                'height' => isset($in['reported_height']) ? (int) $in['reported_height'] : null,
                'duration_ms' => isset($in['reported_duration_ms']) ? (int) $in['reported_duration_ms'] : null,
            ]);
        });
    }

    public function abort(Request $request, Agency $agency, string $upload): JsonResponse
    {
        return $this->run($request, function (User $u) use ($agency, $upload): array {
            $this->uploads->abort($agency, $u, $upload);

            return ['aborted' => true];
        });
    }

    public function thumbnailStart(Request $request, Agency $agency, string $version): JsonResponse
    {
        return $this->run($request, function (User $u) use ($request, $agency, $version): array {
            $in = $this->validate($request, ['size' => ['required', 'integer', 'min:0']]);

            return $this->uploads->thumbnailStart($agency, $u, $version, (int) $in['size']);
        }, Response::HTTP_CREATED);
    }

    public function thumbnailComplete(Request $request, Agency $agency, string $version): JsonResponse
    {
        return $this->run($request, fn (User $u): array => $this->uploads->thumbnailComplete($agency, $u, $version));
    }

    public function play(Request $request, Agency $agency, string $version): JsonResponse
    {
        return $this->run($request, fn (User $u): array => $this->reader->link($agency, $u, $version, 'play'));
    }

    public function download(Request $request, Agency $agency, string $version): JsonResponse
    {
        return $this->run($request, fn (User $u): array => $this->reader->link($agency, $u, $version, 'download'));
    }

    public function thumbnailLink(Request $request, Agency $agency, string $version): JsonResponse
    {
        return $this->run($request, fn (User $u): array => $this->reader->link($agency, $u, $version, 'thumbnail'));
    }

    public function submit(Request $request, Agency $agency, string $job): JsonResponse
    {
        return $this->run($request, fn (User $u): array => $this->reader->submit($agency, $u, $job));
    }

    public function deliverables(Request $request, Agency $agency, string $waveUlid): JsonResponse
    {
        return $this->run($request, fn (User $u): array => $this->reader->deliverables($agency, $u, $waveUlid));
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
