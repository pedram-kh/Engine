<?php

declare(strict_types=1);

namespace App\Modules\Editing\Http\Controllers;

use App\Core\Errors\ErrorResponse;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Editing\Features\ClientAdReviewEnabled;
use App\Modules\Editing\Services\ClientAdBatches;
use App\Modules\Editing\Services\ClientAdFeedback;
use App\Modules\Editing\Services\ClientAdLibrary;
use App\Modules\Editing\Services\ClientAdPreview;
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
    public function __construct(
        private readonly ClientAdBatches $batches,
        private readonly ClientAdFeedback $feedback,
        private readonly ClientAdLibrary $library,
        private readonly ClientAdPreview $previews,
    ) {}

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

    /** R.6.9: "Preview as client" of a sent batch. */
    public function preview(Request $request, Agency $agency, string $batch): JsonResponse
    {
        return $this->run($request, fn (User $u): array => $this->previews->ofBatch($agency, $u, $batch), noStore: true);
    }

    /** R.6.9: "Preview as client" of the creators ticked in the Send dialog. A POST because it carries the message; it writes nothing. */
    public function previewNew(Request $request, Agency $agency, string $wave): JsonResponse
    {
        return $this->run($request, function (User $u) use ($request, $agency, $wave): array {
            $in = $this->validate($request, [
                'name' => ['nullable', 'string', 'max:400'],
                'jobs' => ['present', 'array', 'max:200'],
                'jobs.*' => ['string', 'max:26'],
                'downloads_enabled' => ['required', 'boolean'],
                'note' => ['nullable', 'string', 'max:10000'],
            ]);
            /** @var list<string> $jobs */
            $jobs = array_values((array) $in['jobs']);

            return $this->previews->ofJobs($agency, $u, $wave, $jobs, (string) ($in['name'] ?? ''), isset($in['note']) ? (string) $in['note'] : null, (bool) $in['downloads_enabled']);
        }, noStore: true);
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

    public function feedback(Request $request, Agency $agency, string $batch): JsonResponse
    {
        return $this->run($request, fn (User $u): array => $this->feedback->feedback($agency, $u, $batch));
    }

    public function clientComments(Request $request, Agency $agency, string $batch, string $item): JsonResponse
    {
        return $this->run($request, fn (User $u): array => $this->feedback->clientComments($agency, $u, $batch, $item));
    }

    public function reply(Request $request, Agency $agency, string $comment): JsonResponse
    {
        return $this->run($request, function (User $u) use ($request, $agency, $comment): array {
            $in = $this->validate($request, ['request_id' => ['required', 'string', 'min:8', 'max:64'], 'body' => ['required', 'string', 'max:20000']]);

            return $this->feedback->reply($agency, $u, $comment, (string) $in['body'], (string) $in['request_id']);
        }, Response::HTTP_CREATED);
    }

    public function sendToEditor(Request $request, Agency $agency, string $submission): JsonResponse
    {
        return $this->run($request, function (User $u) use ($request, $agency, $submission): array {
            $in = $this->validate($request, ['notes' => ['nullable', 'array', 'max:500'], 'notes.*' => ['nullable', 'string', 'max:10000']]);
            $notes = [];
            foreach ((array) ($in['notes'] ?? []) as $item => $note) {
                if (is_string($item) && is_string($note)) {
                    $notes[$item] = $note;
                }
            }

            return $this->feedback->sendToEditor($agency, $u, $submission, $notes);
        });
    }

    public function sendAgain(Request $request, Agency $agency, string $batch): JsonResponse
    {
        return $this->run($request, fn (User $u): array => $this->batches->sendAgain($agency, $u, $batch));
    }

    public function library(Request $request, Agency $agency, string $brand): JsonResponse
    {
        return $this->run($request, function (User $u) use ($request, $agency, $brand): array {
            $in = $this->validate($request, ['wave' => ['nullable', 'string', 'max:26']]);

            return $this->library->forAgency($agency, $u, $brand, isset($in['wave']) ? (string) $in['wave'] : null);
        });
    }

    public function libraryPlay(Request $request, Agency $agency, string $item): JsonResponse
    {
        return $this->run($request, fn (User $u): array => $this->library->playForAgency($agency, $u, $item), noStore: true);
    }

    public function libraryDownload(Request $request, Agency $agency, string $item): JsonResponse
    {
        return $this->run($request, fn (User $u): array => $this->library->downloadForAgency($agency, $u, $item), noStore: true);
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
    private function run(Request $request, callable $act, int $status = Response::HTTP_OK, bool $noStore = false): JsonResponse
    {
        if (! ClientAdReviewEnabled::active()) {
            return ErrorResponse::single($request, Response::HTTP_NOT_FOUND, 'not_found', 'Not found.');
        }
        /** @var User $user */
        $user = $request->user();
        try {
            // A signed link lives only in this answer: never cached (RQ12).
            return response()->json(['data' => $act($user)], $status, $noStore ? ['Cache-Control' => 'no-store'] : []);
        } catch (EditingRefused $e) {
            return ErrorResponse::single($request, $e->status, $e->errorCode, $e->getMessage(), meta: $e->meta);
        }
    }
}
