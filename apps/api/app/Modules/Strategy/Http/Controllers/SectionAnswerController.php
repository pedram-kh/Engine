<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Http\Controllers;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Brands\Models\Brand;
use App\Modules\Identity\Models\User;
use App\Modules\Portal\Services\SharedWaveView;
use App\Modules\Strategy\Http\Controllers\Concerns\ResolvesStrategyRoute;
use App\Modules\Strategy\Models\WaveConcept;
use App\Modules\Strategy\Services\ClientActor;
use App\Modules\Strategy\Services\ClientAnswers;
use App\Modules\Strategy\Services\ClientAnswerService;
use App\Modules\Strategy\Services\StrategyRuleViolation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/**
 * PL-5.1 R2: "record on the client's behalf" for one of the three strategy sections (USPs, personas, matrix): approved, changes requested
 * or withdrawn. Same gate as the other on-behalf records (admin and manager), a required reason, an optional name of who at the client
 * said it. Shown only (D6): it never marks a step done.
 */
final class SectionAnswerController
{
    use ResolvesStrategyRoute;

    public function __construct(private readonly ClientAnswerService $answers, private readonly SharedWaveView $view) {}

    /** The standing and history of each section answered so far, for the agency's three strategy steps. */
    public function index(Request $request, Agency $agency, Brand $brand, string $wave): JsonResponse
    {
        if ($off = $this->flagOff($request)) {
            return $off;
        }
        $this->assertBrand($brand, $agency);
        $model = $this->findWave($wave, $agency, $brand);
        Gate::authorize('view', WaveConcept::class);

        $groups = [];
        foreach (ClientAnswers::sectionRows($model->id) as $row) {
            $groups[$row['section'].'|'.($row['market'] ?? '')][] = $row;
        }
        $out = [];
        foreach ($groups as $rows) {
            $first = $rows[0];
            $standing = $first['status'] === 'withdrawn' ? null : $first['status'];
            $now = $this->view->sectionHash($model, $first['section'], $first['market']);
            $out[] = [
                'section' => $first['section'], 'market' => $first['market'], 'standing' => $standing,
                'changed_since_approval' => $standing === 'approved' && $now !== null && $now !== $first['content_hash'],
                'history' => array_map(static fn (array $r): array => array_diff_key($r, ['content_hash' => 1]), $rows),
            ];
        }

        return response()->json(['data' => $out]);
    }

    public function record(Request $request, Agency $agency, Brand $brand, string $wave, string $section): JsonResponse
    {
        if ($off = $this->flagOff($request)) {
            return $off;
        }
        $this->assertBrand($brand, $agency);
        $model = $this->findWave($wave, $agency, $brand);
        Gate::authorize('recordDecision', WaveConcept::class);
        if (! in_array($section, ['usps', 'personas', 'matrix'], true)) {
            abort(404);
        }

        /** @var array{status: string, market?: string|null, reason: string, client_name?: string|null, comment?: string|null} $data */
        $data = Validator::make($request->all(), [
            'status' => ['required', 'string', 'in:approved,changes_requested,withdrawn'],
            'market' => ['sometimes', 'nullable', 'string', 'max:40'],
            'reason' => ['required', 'string', 'min:1', 'max:500'],
            'client_name' => ['sometimes', 'nullable', 'string', 'max:120'],
            'comment' => ['sometimes', 'nullable', 'string', 'max:4000'],
        ])->validate();
        $market = $data['market'] ?? null;
        $hash = $this->view->sectionHash($model, $section, $market);
        if ($hash === null) {
            return $this->refuse($request, StrategyRuleViolation::conflict404());
        }
        $name = trim((string) ($data['client_name'] ?? ''));
        /** @var User $actor */
        $actor = $request->user();

        try {
            $this->answers->section(
                $brand, $model, $section, $market, $hash, $data['status'],
                ClientActor::agency($actor, trim($data['reason']), $name === '' ? null : $name), $data['comment'] ?? null,
            );
        } catch (StrategyRuleViolation $e) {
            return $this->refuse($request, $e);
        }

        return response()->json(['data' => ['section' => $section, 'market' => $market, 'status' => $data['status']]]);
    }
}
