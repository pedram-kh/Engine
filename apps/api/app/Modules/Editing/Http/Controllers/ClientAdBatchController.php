<?php

declare(strict_types=1);

namespace App\Modules\Editing\Http\Controllers;

use App\Core\Errors\ErrorResponse;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Editing\Features\ClientAdReviewEnabled;
use App\Modules\Editing\Services\ClientAdBatches;
use App\Modules\Editing\Services\EditingRefused;
use App\Modules\Identity\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;

/**
 * PL-8 (plan §4.1): client batches, agency side. The order of every editing action: the flag first (off, or any flag it needs off: 404
 * `not_found` before the body is read and before any batch table is queried), then the service, which checks the role and finds the
 * wave, job or batch by ulid INSIDE the agency (anything else is the same 404).
 */
final class ClientAdBatchController
{
    public function __construct(private readonly ClientAdBatches $batches) {}

    public function index(Request $request, Agency $agency, string $wave): JsonResponse
    {
        return $this->run($request, fn (User $u): array => $this->batches->list($agency, $u, $wave));
    }

    public function store(Request $request, Agency $agency, string $wave): JsonResponse
    {
        return $this->run($request, function (User $u) use ($request, $agency, $wave): array {
            $in = $this->validate($request, [
                'name' => ['required', 'string', 'max:400'],
                'jobs' => ['present', 'array', 'max:200'],
                'jobs.*' => ['string', 'max:26'],
                'downloads_enabled' => ['required', 'boolean'],
                'note' => ['nullable', 'string', 'max:10000'],
            ]);
            /** @var list<string> $jobs */
            $jobs = array_values((array) $in['jobs']);

            return $this->batches->send($agency, $u, $wave, (string) $in['name'], $jobs, (bool) $in['downloads_enabled'], isset($in['note']) ? (string) $in['note'] : null);
        }, Response::HTTP_CREATED);
    }

    public function show(Request $request, Agency $agency, string $batch): JsonResponse
    {
        return $this->run($request, fn (User $u): array => $this->batches->show($agency, $u, $batch));
    }

    public function downloads(Request $request, Agency $agency, string $batch): JsonResponse
    {
        return $this->run($request, function (User $u) use ($request, $agency, $batch): array {
            $in = $this->validate($request, ['enabled' => ['required', 'boolean'], 'revision' => ['required', 'integer', 'min:1']]);

            return $this->batches->setDownloads($agency, $u, $batch, (bool) $in['enabled'], (int) $in['revision']);
        });
    }

    public function withdraw(Request $request, Agency $agency, string $batch): JsonResponse
    {
        return $this->run($request, fn (User $u): array => $this->batches->withdraw($agency, $u, $batch));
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
        if (! ClientAdReviewEnabled::active()) {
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
