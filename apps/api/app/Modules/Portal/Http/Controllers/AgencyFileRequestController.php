<?php

declare(strict_types=1);

namespace App\Modules\Portal\Http\Controllers;

use App\Core\Errors\ErrorResponse;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Brands\Models\Brand;
use App\Modules\Brands\Models\BrandFile;
use App\Modules\Identity\Models\User;
use App\Modules\Portal\Features\ClientOnboardingEnabled;
use App\Modules\Portal\Models\BrandClientFile;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Models\FileRequest;
use App\Modules\Portal\Services\ClientAccessViolation;
use App\Modules\Portal\Services\FileRequestService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/**
 * PL-6X.2 agency side of file requests on one brand (rulings 3, 10, 11). Order, as every Client access route: the flag (404), the brand of THIS
 * agency (404), then the role (403): any role may read, admin and manager may create and withdraw. A request is looked up by agency, brand and ulid.
 */
final class AgencyFileRequestController
{
    public function __construct(private readonly FileRequestService $requests) {}

    public function index(Request $request, Agency $agency, Brand $brand): JsonResponse
    {
        return $this->guard($request, $agency, $brand, 'viewAny', function () use ($brand): JsonResponse {
            $rows = FileRequest::query()->withoutGlobalScopes()->where('brand_id', $brand->id)->orderByDesc('id')->get();

            return response()->json(['data' => $rows->map(fn (FileRequest $r): array => $this->present($r))->values()->all()]);
        });
    }

    public function store(Request $request, Agency $agency, Brand $brand): JsonResponse
    {
        return $this->guard($request, $agency, $brand, 'manage', function () use ($request, $agency, $brand): JsonResponse {
            $data = Validator::make($request->all(), ['title' => ['required', 'string', 'max:400']])->validate();

            return response()->json(['data' => $this->present($this->requests->create($agency, $brand, $this->actor($request), $data['title']))], 201);
        });
    }

    public function withdraw(Request $request, Agency $agency, Brand $brand, string $fileRequest): JsonResponse
    {
        return $this->guard($request, $agency, $brand, 'manage', function () use ($request, $agency, $brand, $fileRequest): JsonResponse {
            $row = FileRequest::query()->withoutGlobalScopes()->where('ulid', $fileRequest)->where('agency_id', $agency->id)->where('brand_id', $brand->id)->first();
            if ($row === null) {
                return ErrorResponse::single($request, 404, 'not_found', 'Not found.');
            }

            return response()->json(['data' => $this->present($this->requests->withdraw($agency, $brand, $this->actor($request), $row))]);
        });
    }

    /** @return array<string, mixed> */
    private function present(FileRequest $r): array
    {
        // A4: every file linked to this request, oldest first (a fulfilled request can have several).
        $files = [];
        if ($r->status === FileRequest::FULFILLED) {
            $marks = BrandClientFile::query()->withoutGlobalScopes()->where('file_request_id', $r->id)->orderBy('id')->get();
            foreach ($marks as $mark) {
                $brandFile = BrandFile::withTrashed()->withoutGlobalScopes()->with('uploadedByClientPerson')->find($mark->brand_file_id);
                if ($brandFile !== null) {
                    $by = $brandFile->uploadedByClientPerson;
                    $files[] = ['id' => $brandFile->ulid, 'name' => $brandFile->original_filename, 'uploaded_by' => $by?->getAttributeValue('name'), 'deleted' => $brandFile->trashed()];
                }
            }
        }
        $by = $r->requested_by_user_id === null ? null : User::query()->whereKey($r->requested_by_user_id)->value('name');

        return [
            'id' => $r->ulid,
            'title' => $r->title,
            'status' => $r->status,
            'requested_by' => $by,
            'requested_at' => $r->created_at->toIso8601String(),
            'fulfilled_at' => $r->fulfilled_at?->toIso8601String(),
            'withdrawn_at' => $r->withdrawn_at?->toIso8601String(),
            'files' => $files,
        ];
    }

    /** @param callable(): JsonResponse $do */
    private function guard(Request $request, Agency $agency, Brand $brand, string $ability, callable $do): JsonResponse
    {
        if (! ClientOnboardingEnabled::active()) {
            return ErrorResponse::single($request, 404, 'not_found', 'Not found.');
        }
        if ($brand->agency_id !== $agency->id) {
            abort(404);
        }
        Gate::authorize($ability, ClientPerson::class);
        try {
            return $do();
        } catch (ClientAccessViolation $e) {
            return ErrorResponse::single($request, $e->status, $e->errorCode, $e->getMessage());
        }
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        if (! $user instanceof User) {
            abort(401);
        }

        return $user;
    }
}
