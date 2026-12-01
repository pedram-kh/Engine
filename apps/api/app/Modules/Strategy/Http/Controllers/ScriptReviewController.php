<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Http\Controllers;

use App\Core\Errors\ErrorResponse;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Brands\Models\Brand;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Enums\ScriptStatus;
use App\Modules\Strategy\Features\CreatorsScriptsEnabled;
use App\Modules\Strategy\Http\Controllers\Concerns\ResolvesStrategyRoute;
use App\Modules\Strategy\Http\Resources\ScriptPresenter;
use App\Modules\Strategy\Http\Resources\ScriptVersionPresenter;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Strategy\Models\WaveScriptVersionImage;
use App\Modules\Strategy\Services\ScriptDecisionService;
use App\Modules\Strategy\Services\ScriptImageStorage;
use App\Modules\Strategy\Services\ScriptStatusService;
use App\Modules\Strategy\Services\ScriptVersionService;
use App\Modules\Strategy\Services\StrategyRuleViolation;
use App\Modules\Strategy\Services\StrategyText;
use App\Modules\Strategy\StrategyLimits;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * PL-3.3 — review of a script: its status, its versions and the client's decisions. Order in every action: ALL THREE flags
 * (404 `not_found`, before the policy and before the body is read), the brand (404), the wave (404), the policy, validation,
 * the service. `{script}` is a plain ulid looked up THROUGH the wave in the services.
 */
final class ScriptReviewController
{
    use ResolvesStrategyRoute;

    public function __construct(private readonly ScriptStatusService $status, private readonly ScriptVersionService $versions, private readonly ScriptDecisionService $decisions) {}

    /** A manual move: Draft to Internal review, Changes requested to Internal review, back to Draft. Every agency role. */
    public function status(Request $request, Agency $agency, Brand $brand, string $wave, string $script): JsonResponse
    {
        if ($off = $this->flagOff($request)) {
            return $off;
        }
        $this->assertBrand($brand, $agency);
        $model = $this->findWave($wave, $agency, $brand);
        Gate::authorize('manageScripts', WaveScript::class);

        /** @var array{to: string, expected_from: string} $data */
        $data = Validator::make($request->all(), [
            'to' => ['required', 'string', Rule::in([ScriptStatus::Draft->value, ScriptStatus::InternalReview->value])],
            'expected_from' => ['required', 'string', Rule::enum(ScriptStatus::class)],
        ])->validate();
        /** @var User $actor */
        $actor = $request->user();

        try {
            $row = $this->status->move($brand, $model, $actor, $script, ScriptStatus::from($data['to']), ScriptStatus::from($data['expected_from']));
        } catch (StrategyRuleViolation $e) {
            return $this->refuse($request, $e);
        }

        return response()->json(['data' => ScriptPresenter::script($row->refresh())]);
    }

    /** The versions of a script, newest first. A script that was archived keeps its versions readable. */
    public function versions(Request $request, Agency $agency, Brand $brand, string $wave, string $script): JsonResponse
    {
        if ($off = $this->flagOff($request)) {
            return $off;
        }
        $this->assertBrand($brand, $agency);
        $model = $this->findWave($wave, $agency, $brand);
        Gate::authorize('view', WaveScript::class);

        $row = WaveScript::query()->where('wave_id', $model->id)->where('ulid', $script)->first();
        if ($row === null) {
            return ErrorResponse::single($request, Response::HTTP_NOT_FOUND, 'not_found', 'Not found.');
        }

        return response()->json(['data' => ScriptVersionPresenter::list($row)]);
    }

    /** SEND: freeze the script as the next version and move it to Client review. Every agency role. */
    public function send(Request $request, Agency $agency, Brand $brand, string $wave, string $script): JsonResponse
    {
        if ($off = $this->flagOff($request)) {
            return $off;
        }
        $this->assertBrand($brand, $agency);
        $model = $this->findWave($wave, $agency, $brand);
        Gate::authorize('manageScripts', WaveScript::class);
        /** @var User $actor */
        $actor = $request->user();

        try {
            $version = $this->versions->send($brand, $model, $actor, $script);
        } catch (StrategyRuleViolation $e) {
            return $this->refuse($request, $e);
        }
        $row = WaveScript::query()->whereKey($version->script_id)->firstOrFail();

        return response()->json(['data' => ScriptVersionPresenter::one($version, $row), 'meta' => ['script' => ScriptPresenter::script($row)]], Response::HTTP_CREATED);
    }

    /** One version: the snapshot in the live shape and its decisions. */
    public function version(Request $request, Agency $agency, Brand $brand, string $wave, string $script, int $number): JsonResponse
    {
        if ($off = $this->flagOff($request)) {
            return $off;
        }
        $this->assertBrand($brand, $agency);
        $model = $this->findWave($wave, $agency, $brand);
        Gate::authorize('view', WaveScript::class);

        try {
            $version = ScriptVersionService::find($model, $script, $number);
        } catch (StrategyRuleViolation $e) {
            return $this->refuse($request, $e);
        }

        return response()->json(['data' => ScriptVersionPresenter::one($version, WaveScript::query()->whereKey($version->script_id)->firstOrFail())]);
    }

    /** Record the client's decision on a version. Admin and manager only. */
    public function decide(Request $request, Agency $agency, Brand $brand, string $wave, string $script, int $number): JsonResponse
    {
        if ($off = $this->flagOff($request)) {
            return $off;
        }
        $this->assertBrand($brand, $agency);
        $model = $this->findWave($wave, $agency, $brand);
        Gate::authorize('decideScripts', WaveScript::class);

        $input = StrategyText::cleanInput($request->all(), ['client_name', 'note', 'comment', 'reason']);

        /** @var array{status: string, client_name?: string|null, note?: string|null, comment?: string|null, reason: string, expected_latest_number: int} $data */
        $data = Validator::make($input, [
            'status' => ['required', 'string', Rule::in(['approved', 'changes_requested'])],
            'client_name' => ['sometimes', 'nullable', 'string', 'max:80'],
            'note' => ['sometimes', 'nullable', 'string', 'max:'.StrategyLimits::DECISION_NOTE],
            'comment' => ['sometimes', 'nullable', 'string', 'max:'.StrategyLimits::DECISION_COMMENT],
            // PL-5.1 ruling 8: why an agency user records this for the client (required); who at the client said it is optional.
            'reason' => ['required', 'string', 'min:1', 'max:500'],
            'expected_latest_number' => ['required', 'integer', 'min:1'],
        ])->validate();
        /** @var User $actor */
        $actor = $request->user();

        try {
            $this->decisions->record($brand, $model, $actor, $script, $number, $data);
            $version = ScriptVersionService::find($model, $script, $number);
        } catch (StrategyRuleViolation $e) {
            return $this->refuse($request, $e);
        }
        $row = WaveScript::query()->whereKey($version->script_id)->firstOrFail();

        return response()->json(['data' => ScriptVersionPresenter::one($version, $row), 'meta' => ['script' => ScriptPresenter::script($row)]], Response::HTTP_CREATED);
    }

    public function versionImageFile(Request $request, Agency $agency, Brand $brand, string $wave, string $script, int $number, string $image): StreamedResponse|JsonResponse
    {
        return $this->streamVersionImage($request, $agency, $brand, $wave, $script, $number, $image, thumbnail: false);
    }

    public function versionImageThumbnail(Request $request, Agency $agency, Brand $brand, string $wave, string $script, int $number, string $image): StreamedResponse|JsonResponse
    {
        return $this->streamVersionImage($request, $agency, $brand, $wave, $script, $number, $image, thumbnail: true);
    }

    private function streamVersionImage(Request $request, Agency $agency, Brand $brand, string $wave, string $script, int $number, string $image, bool $thumbnail): StreamedResponse|JsonResponse
    {
        if ($off = $this->flagOff($request)) {
            return $off;
        }
        $this->assertBrand($brand, $agency);
        $model = $this->findWave($wave, $agency, $brand);
        Gate::authorize('view', WaveScript::class);

        try {
            $version = ScriptVersionService::find($model, $script, $number);
        } catch (StrategyRuleViolation $e) {
            return $this->refuse($request, $e);
        }
        $img = WaveScriptVersionImage::query()->where('version_id', $version->id)->where('ulid', $image)->first();
        $key = $thumbnail ? $img?->thumb_key : $img?->storage_key;
        $disk = ScriptImageStorage::disk();
        $stream = ($img === null || $key === null || ! $disk->exists($key)) ? null : $disk->readStream($key);
        if (! is_resource($stream)) {
            return ErrorResponse::single($request, Response::HTTP_NOT_FOUND, 'not_found', 'Not found.');
        }

        $mime = $thumbnail ? 'image/jpeg' : (string) $img->mime_type;
        $attachment = ! $thumbnail && $request->boolean('download');
        $name = $thumbnail ? 'thumbnail.jpg' : preg_replace('/[^A-Za-z0-9._ -]/', '_', $img->original_filename);

        return response()->stream(static function () use ($stream): void {
            fpassthru($stream);
            fclose($stream);
        }, 200, [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=300',
            'Content-Disposition' => ($attachment ? 'attachment' : 'inline').'; filename="'.$name.'"',
        ]);
    }

    /** All three flags, read the sprint flag FIRST (it short-circuits). */
    private function flagOff(Request $request): ?JsonResponse
    {
        if (CreatorsScriptsEnabled::active()) {
            return null;
        }

        return ErrorResponse::single($request, Response::HTTP_NOT_FOUND, 'not_found', 'Not found.');
    }
}
