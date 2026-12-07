<?php

declare(strict_types=1);

namespace App\Modules\Portal\Http\Controllers;

use App\Modules\Portal\Features\ClientOnboardingEnabled;
use App\Modules\Portal\Http\PortalResponse;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Questionnaire\ClientFileLimits;
use App\Modules\Portal\Questionnaire\Http\RespondsToQuestionnaire;
use App\Modules\Portal\Questionnaire\QuestionnaireRefused;
use App\Modules\Portal\Services\ClientFiles;
use App\Modules\Portal\Services\FileRequestService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * PL-6X.2 Files: the files the brand's own people sent, and sending one (straight to the store in parts). The person is ALWAYS the signed-in
 * one; the brand is theirs and never a parameter. With the flag off, and for anything that is not theirs, the answer is the portal's one fixed
 * 404 BEFORE the body is looked at. Every write is POST behind a named rate limit. A signed link is returned and never kept.
 */
final class PortalFilesController
{
    use RespondsToQuestionnaire;

    public function __construct(private readonly ClientFiles $files, private readonly FileRequestService $requests) {}

    public function index(Request $request): JsonResponse
    {
        return $this->run($request, fn (ClientPerson $person) => PortalResponse::data(['data' => [
            'files' => $this->files->list($person)->map(fn ($f): array => $this->files->present($f, $person))->values()->all(),
            'requests' => $this->requests->openFor($person->brand_id)->map(static fn ($r): array => FileRequestService::presentForClient($r))->values()->all(),
            // A4: requests answered within the last 14 days; each still takes "Add another file".
            'fulfilled' => $this->requests->fulfilledFor($person->brand_id)->map(static fn ($r): array => FileRequestService::presentFulfilledForClient($r))->values()->all(),
            'max_bytes' => ClientFileLimits::MAX_BYTES,
        ]]));
    }

    public function start(Request $request): JsonResponse
    {
        return $this->run($request, function (ClientPerson $person) use ($request) {
            $v = Validator::make($request->all(), ['name' => ['required', 'string', 'min:1', 'max:1000'], 'bytes' => ['required', 'integer', 'min:0'], 'mime' => ['sometimes', 'nullable', 'string', 'max:200'], 'request' => ['sometimes', 'nullable', 'string', 'size:26']])->validate();

            return PortalResponse::data(['data' => $this->files->start($person, (string) $v['name'], (int) $v['bytes'], $v['mime'] ?? null, $v['request'] ?? null)]);
        });
    }

    public function resume(Request $request, string $upload): JsonResponse
    {
        return $this->run($request, fn (ClientPerson $person) => PortalResponse::data(['data' => $this->files->resume($person, $upload)]));
    }

    public function signParts(Request $request, string $upload): JsonResponse
    {
        return $this->run($request, function (ClientPerson $person) use ($request, $upload) {
            $v = Validator::make($request->all(), ['parts' => ['required', 'array', 'min:1', 'max:10'], 'parts.*' => ['integer', 'min:1', 'max:10000']])->validate();

            return PortalResponse::data(['data' => $this->files->signParts($person, $upload, array_values(array_map('intval', $v['parts'])))]);
        });
    }

    public function complete(Request $request, string $upload): JsonResponse
    {
        return $this->run($request, function (ClientPerson $person) use ($request, $upload) {
            // The optional note for the agency (A3): text only, cleaned first, then at most 500 characters of what is kept.
            // The input is called `client_note` (the gate PortalGatesTest G3 allows no field called `note` in a portal controller).
            $raw = $request->input('client_note');
            $request->merge(['client_note' => is_string($raw) ? ClientFiles::cleanNote($raw) : $raw]);
            $v = Validator::make($request->all(), ['client_note' => ['sometimes', 'nullable', 'string', 'max:'.ClientFileLimits::NOTE_MAX]])->validate();

            return PortalResponse::data(['data' => $this->files->complete($person, $upload, $v['client_note'] ?? null)]);
        });
    }

    public function abort(Request $request, string $upload): JsonResponse
    {
        return $this->run($request, function (ClientPerson $person) use ($upload) {
            $this->files->abort($person, $upload);

            return PortalResponse::data(['data' => ['aborted' => true]]);
        });
    }

    public function remove(Request $request, string $file): JsonResponse
    {
        return $this->run($request, function (ClientPerson $person) use ($file) {
            $this->files->remove($person, $file);

            return PortalResponse::data(['data' => ['removed' => true]]);
        });
    }

    public function download(Request $request, string $file): JsonResponse
    {
        return $this->run($request, fn (ClientPerson $person) => PortalResponse::data(['data' => ['url' => $this->files->download($person, $file), 'expires_in' => 300]]));
    }

    /** The flag, then the person (a fixed 404 when off), then the work; a refusal is answered by the questionnaire's shared rule. @param callable(ClientPerson): JsonResponse $do */
    private function run(Request $request, callable $do): JsonResponse
    {
        if (! ClientOnboardingEnabled::active()) {
            return PortalResponse::notFound();
        }
        $person = $request->attributes->get('client_person');
        if (! $person instanceof ClientPerson) {
            abort(401);
        }
        try {
            return $do($person);
        } catch (QuestionnaireRefused $e) {
            return $this->refused($request, $e, $person);
        }
    }
}
