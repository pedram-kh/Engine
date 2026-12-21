<?php

declare(strict_types=1);

namespace App\Modules\Editing\Http\Controllers;

use App\Core\Errors\ErrorResponse;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Editing\Features\EditingEnabled;
use App\Modules\Editing\Models\EditingJob;
use App\Modules\Editing\Models\WaveEditingSettings;
use App\Modules\Editing\Services\BrandKit;
use App\Modules\Editing\Services\EditingAccess;
use App\Modules\Editing\Services\EditingAssignments;
use App\Modules\Editing\Services\EditingJobReader;
use App\Modules\Editing\Services\EditingMessages;
use App\Modules\Editing\Services\EditingRefused;
use App\Modules\Editing\Services\WaveEditingSpec;
use App\Modules\Identity\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;

/**
 * PL-7.1 (plan §2): the editing routes. Order in every action: the flag (`editing_enabled` and what it needs; off is 404 `not_found`
 * before the body is read and with no query of an editing table), then the service, which checks the role and finds the job, file or
 * wave by ulid inside the agency (anything else is the same 404). Refusals carry a stable code and a plain sentence.
 */
final class EditingController
{
    public function __construct(
        private readonly EditingJobReader $reader,
        private readonly EditingAssignments $assignments,
        private readonly EditingMessages $messages,
        private readonly WaveEditingSpec $spec,
        private readonly BrandKit $kit,
    ) {}

    public function index(Request $request, Agency $agency): JsonResponse
    {
        return $this->run($request, function (User $u) use ($request, $agency): array {
            $scope = (string) $request->query('scope', EditingAccess::isEditor($u) ? 'mine' : 'all');
            $wave = $request->query('wave');

            return $this->reader->list($agency, $u, $scope, is_string($wave) && $wave !== '' ? $wave : null);
        });
    }

    public function counts(Request $request, Agency $agency): JsonResponse
    {
        return $this->run($request, fn (User $u): array => $this->reader->counts($agency, $u));
    }

    public function show(Request $request, Agency $agency, string $job): JsonResponse
    {
        return $this->run($request, fn (User $u): array => $this->reader->show($agency, $u, $job));
    }

    public function claim(Request $request, Agency $agency, string $job): JsonResponse
    {
        return $this->run($request, fn (User $u): array => $this->jobOut($agency, $u, $this->assignments->claim($agency, $u, $job)));
    }

    public function assign(Request $request, Agency $agency, string $job): JsonResponse
    {
        return $this->run($request, function (User $u) use ($request, $agency, $job): array {
            $in = $this->validate($request, ['editor' => ['required', 'string', 'size:26'], 'revision' => ['required', 'integer', 'min:0']]);

            return $this->jobOut($agency, $u, $this->assignments->assign($agency, $u, $job, (string) $in['editor'], (int) $in['revision']));
        });
    }

    /** Staging walk, part 4: a held job goes to the pool. */
    public function release(Request $request, Agency $agency, string $job): JsonResponse
    {
        return $this->run($request, function (User $u) use ($request, $agency, $job): array {
            EditingAccess::assertManager($u);
            $in = $this->validate($request, ['revision' => ['required', 'integer', 'min:0']]);

            return $this->jobOut($agency, $u, $this->assignments->release($agency, $u, $job, (int) $in['revision']));
        });
    }

    public function releaseMany(Request $request, Agency $agency, string $waveUlid): JsonResponse
    {
        return $this->run($request, function (User $u) use ($request, $agency, $waveUlid): array {
            EditingAccess::assertManager($u);
            $in = $this->validate($request, ['jobs' => ['required', 'array', 'min:1', 'max:500'], 'jobs.*' => ['required', 'string', 'size:26']]);

            return $this->assignments->releaseMany($agency, $u, $waveUlid, array_values(array_map('strval', (array) $in['jobs'])));
        });
    }

    public function unassign(Request $request, Agency $agency, string $job): JsonResponse
    {
        return $this->run($request, function (User $u) use ($request, $agency, $job): array {
            $in = $this->validate($request, ['revision' => ['required', 'integer', 'min:0']]);

            return $this->jobOut($agency, $u, $this->assignments->unassign($agency, $u, $job, (int) $in['revision']));
        });
    }

    public function notes(Request $request, Agency $agency, string $job): JsonResponse
    {
        return $this->run($request, function (User $u) use ($request, $agency, $job): array {
            $in = $this->validate($request, ['notes' => ['present', 'nullable', 'string', 'max:20000'], 'revision' => ['required', 'integer', 'min:0']]);

            return $this->jobOut($agency, $u, $this->assignments->notes($agency, $u, $job, isset($in['notes']) ? (string) $in['notes'] : null, (int) $in['revision']));
        });
    }

    public function due(Request $request, Agency $agency, string $job): JsonResponse
    {
        return $this->run($request, function (User $u) use ($request, $agency, $job): array {
            $in = $this->validate($request, ['due_on' => ['present', 'nullable', 'date_format:Y-m-d'], 'revision' => ['required', 'integer', 'min:0']]);

            return $this->jobOut($agency, $u, $this->assignments->due($agency, $u, $job, isset($in['due_on']) ? (string) $in['due_on'] : null, (int) $in['revision']));
        });
    }

    public function footageLinks(Request $request, Agency $agency, string $job): JsonResponse
    {
        return $this->run($request, function (User $u) use ($request, $agency, $job): array {
            $in = $this->validate($request, ['files' => ['required', 'array', 'min:1', 'max:'.EditingJobReader::LINKS_PER_CALL], 'files.*' => ['required', 'string', 'size:26']]);

            return $this->reader->links($agency, $u, $job, array_values(array_map('strval', (array) $in['files'])));
        });
    }

    public function messages(Request $request, Agency $agency, string $job): JsonResponse
    {
        return $this->run($request, fn (User $u): array => $this->messages->list($agency, $u, $job));
    }

    public function postMessage(Request $request, Agency $agency, string $job): JsonResponse
    {
        return $this->run($request, function (User $u) use ($request, $agency, $job): array {
            $in = $this->validate($request, ['body' => ['required', 'string', 'max:20000'], 'request_id' => ['required', 'string', 'min:8', 'max:64', 'regex:/^[A-Za-z0-9_-]+$/']]);

            return $this->messages->post($agency, $u, $job, (string) $in['body'], (string) $in['request_id']);
        });
    }

    public function editMessage(Request $request, Agency $agency, string $job, string $message): JsonResponse
    {
        return $this->run($request, function (User $u) use ($request, $agency, $job, $message): array {
            $in = $this->validate($request, ['body' => ['required', 'string', 'max:20000']]);

            return $this->messages->edit($agency, $u, $job, $message, (string) $in['body']);
        });
    }

    public function removeMessage(Request $request, Agency $agency, string $job, string $message): JsonResponse
    {
        return $this->run($request, function (User $u) use ($agency, $job, $message): array {
            $this->messages->remove($agency, $u, $job, $message);

            return ['removed' => true];
        });
    }

    public function settings(Request $request, Agency $agency, string $waveUlid): JsonResponse
    {
        return $this->run($request, function (User $u) use ($agency, $waveUlid): array {
            $wave = $this->spec->wave($agency, $waveUlid);
            $holds = EditingAccess::isEditor($u) && EditingJob::query()->withoutGlobalScopes()->where('wave_id', $wave->id)->where('editor_user_id', $u->id)->exists();
            if (! EditingAccess::isTeam($u) && ! $holds) {
                throw EditingRefused::notFound();
            }

            return WaveEditingSpec::present($wave);
        });
    }

    public function saveSettings(Request $request, Agency $agency, string $waveUlid): JsonResponse
    {
        return $this->run($request, function (User $u) use ($request, $agency, $waveUlid): array {
            EditingAccess::assertManager($u);
            $in = $this->validate($request, [
                'aspect_ratios' => ['required', 'array', 'min:1', 'max:4'], 'aspect_ratios.*' => ['required', 'string', 'in:'.implode(',', WaveEditingSettings::ASPECT_RATIOS)],
                'min_seconds' => ['present', 'nullable', 'integer', 'min:1', 'max:600'], 'max_seconds' => ['present', 'nullable', 'integer', 'min:1', 'max:600'],
                'subtitles' => ['present', 'nullable', 'string', 'max:300'], 'placement' => ['present', 'nullable', 'string', 'max:300'], 'end_card' => ['present', 'nullable', 'string', 'max:300'],
                'edits_due_days_before_go_live' => ['required', 'integer', 'min:0', 'max:365'], 'revision' => ['required', 'integer', 'min:0'],
            ]);

            return $this->spec->save($agency, $u, $waveUlid, $in);
        });
    }

    public function kit(Request $request, Agency $agency, string $brandUlid): JsonResponse
    {
        return $this->run($request, fn (User $u): array => $this->kit->list($agency, $u, $brandUlid));
    }

    public function kitStart(Request $request, Agency $agency, string $brandUlid): JsonResponse
    {
        return $this->run($request, function (User $u) use ($request, $agency, $brandUlid): array {
            EditingAccess::assertManager($u);
            $in = $this->validate($request, ['filename' => ['required', 'string', 'max:1000'], 'size' => ['required', 'integer', 'min:0'], 'mime' => ['present', 'nullable', 'string', 'max:255'], 'kind' => ['required', 'string']]);

            return $this->kit->start($agency, $u, $brandUlid, (string) $in['filename'], (int) $in['size'], isset($in['mime']) ? (string) $in['mime'] : null, (string) $in['kind']);
        }, Response::HTTP_CREATED);
    }

    public function kitParts(Request $request, Agency $agency, string $upload): JsonResponse
    {
        return $this->run($request, function (User $u) use ($request, $agency, $upload): array {
            EditingAccess::assertManager($u);
            $in = $this->validate($request, ['parts' => ['required', 'array', 'min:1'], 'parts.*' => ['required', 'integer']]);

            return $this->kit->signParts($agency, $u, $upload, array_values(array_map('intval', (array) $in['parts'])));
        });
    }

    public function kitResume(Request $request, Agency $agency, string $upload): JsonResponse
    {
        return $this->run($request, fn (User $u): array => $this->kit->resume($agency, $u, $upload));
    }

    public function kitComplete(Request $request, Agency $agency, string $upload): JsonResponse
    {
        return $this->run($request, fn (User $u): array => $this->kit->complete($agency, $u, $upload));
    }

    public function kitAbort(Request $request, Agency $agency, string $upload): JsonResponse
    {
        return $this->run($request, function (User $u) use ($agency, $upload): array {
            $this->kit->abort($agency, $u, $upload);

            return ['aborted' => true];
        });
    }

    public function kitRemove(Request $request, Agency $agency, string $file): JsonResponse
    {
        return $this->run($request, function (User $u) use ($agency, $file): array {
            $this->kit->remove($agency, $u, $file);

            return ['removed' => true];
        });
    }

    public function kitLink(Request $request, Agency $agency, string $file): JsonResponse
    {
        return $this->run($request, fn (User $u): array => $this->kit->link($agency, $u, $file));
    }

    /** @return array<string, mixed> */
    private function jobOut(Agency $agency, User $u, EditingJob $job): array
    {
        return $this->reader->show($agency, $u, $job->ulid);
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
