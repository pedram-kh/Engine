<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Http\Controllers;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Brands\Models\Brand;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Http\Controllers\Concerns\ResolvesStrategyRoute;
use App\Modules\Strategy\Models\WaveClientComment;
use App\Modules\Strategy\Services\ClientActor;
use App\Modules\Strategy\Services\ClientComments;
use App\Modules\Strategy\Services\ClientCommentService;
use App\Modules\Strategy\Services\ClientCommentView;
use App\Modules\Strategy\Services\StrategyRuleViolation;
use App\Modules\Waves\Models\Wave;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/**
 * PL-5.1 S8: the agency's side of the comment threads between the brand's people and the agency (NOT the internal notes). Order in every
 * action: flags, brand, wave (404), policy, validation, service. Every agency role reads, comments, replies and resolves; the author edits
 * and deletes their own; only an admin removes the text of a single comment. The list is one item (a concept, a creator, a script or a
 * section) with its open and resolved counts.
 */
final class ClientCommentController
{
    use ResolvesStrategyRoute;

    public function __construct(private readonly ClientCommentService $comments) {}

    public function index(Request $request, Agency $agency, Brand $brand, string $wave): JsonResponse
    {
        if ($off = $this->flagOff($request)) {
            return $off;
        }
        $this->assertBrand($brand, $agency);
        $model = $this->findWave($wave, $agency, $brand);
        Gate::authorize('view', WaveClientComment::class);

        $anchor = ClientComments::resolveAnchor($model, $this->spec($request->query()));
        if ($anchor === null) {
            return $this->refuse($request, StrategyRuleViolation::conflict404());
        }
        /** @var User $user */
        $user = $request->user();

        return response()->json(['data' => ClientCommentView::narrow(ClientCommentView::forItem($model, $this->item($anchor), null, $user), $anchor)]);
    }

    public function store(Request $request, Agency $agency, Brand $brand, string $wave): JsonResponse
    {
        if ($off = $this->flagOff($request)) {
            return $off;
        }
        $this->assertBrand($brand, $agency);
        $model = $this->findWave($wave, $agency, $brand);
        Gate::authorize('create', WaveClientComment::class);

        $anchor = ClientComments::resolveAnchor($model, $this->spec($request->all()));
        if ($anchor === null) {
            return $this->refuse($request, StrategyRuleViolation::conflict404());
        }
        $data = $this->body($request);

        return $this->guard($request, function () use ($brand, $model, $anchor, $data, $request): JsonResponse {
            $row = $this->comments->post($brand, $model, $anchor, $data['body'], $this->actor($request), $data['request_id'] ?? null);

            return $this->one($model, $row, $request, Response::HTTP_CREATED);
        });
    }

    public function reply(Request $request, Agency $agency, Brand $brand, string $wave, string $comment): JsonResponse
    {
        if ($off = $this->flagOff($request)) {
            return $off;
        }
        $this->assertBrand($brand, $agency);
        $model = $this->findWave($wave, $agency, $brand);
        Gate::authorize('create', WaveClientComment::class);
        $data = $this->body($request);

        return $this->guard($request, function () use ($brand, $model, $comment, $data, $request): JsonResponse {
            $row = $this->comments->reply($brand, $model, $comment, $data['body'], $this->actor($request), $data['request_id'] ?? null);

            return $this->one($model, $row, $request, Response::HTTP_CREATED);
        });
    }

    public function update(Request $request, Agency $agency, Brand $brand, string $wave, string $comment): JsonResponse
    {
        if ($off = $this->flagOff($request)) {
            return $off;
        }
        $this->assertBrand($brand, $agency);
        $model = $this->findWave($wave, $agency, $brand);
        Gate::authorize('update', WaveClientComment::class);
        $data = $this->body($request);

        return $this->guard($request, function () use ($brand, $model, $comment, $data, $request): JsonResponse {
            return $this->one($model, $this->comments->edit($brand, $model, $comment, $data['body'], $this->actor($request)), $request);
        });
    }

    public function destroy(Request $request, Agency $agency, Brand $brand, string $wave, string $comment): JsonResponse|Response
    {
        if ($off = $this->flagOff($request)) {
            return $off;
        }
        $this->assertBrand($brand, $agency);
        $model = $this->findWave($wave, $agency, $brand);
        Gate::authorize('delete', WaveClientComment::class);

        return $this->guard($request, function () use ($brand, $model, $comment, $request): Response {
            $this->comments->delete($brand, $model, $comment, $this->actor($request));

            return response()->noContent();
        });
    }

    public function resolve(Request $request, Agency $agency, Brand $brand, string $wave, string $comment): JsonResponse
    {
        if ($off = $this->flagOff($request)) {
            return $off;
        }
        $this->assertBrand($brand, $agency);
        $model = $this->findWave($wave, $agency, $brand);
        Gate::authorize('update', WaveClientComment::class);

        return $this->guard($request, fn (): JsonResponse => $this->one($model, $this->comments->resolve($brand, $model, $comment, $this->actor($request)), $request));
    }

    public function reopen(Request $request, Agency $agency, Brand $brand, string $wave, string $comment): JsonResponse
    {
        if ($off = $this->flagOff($request)) {
            return $off;
        }
        $this->assertBrand($brand, $agency);
        $model = $this->findWave($wave, $agency, $brand);
        Gate::authorize('update', WaveClientComment::class);

        return $this->guard($request, fn (): JsonResponse => $this->one($model, $this->comments->reopen($brand, $model, $comment, $this->actor($request)), $request));
    }

    public function removeText(Request $request, Agency $agency, Brand $brand, string $wave, string $comment): JsonResponse
    {
        if ($off = $this->flagOff($request)) {
            return $off;
        }
        $this->assertBrand($brand, $agency);
        $model = $this->findWave($wave, $agency, $brand);
        Gate::authorize('removeCommentText', WaveClientComment::class);

        return $this->guard($request, fn (): JsonResponse => $this->one($model, $this->comments->removeText($brand, $model, $comment, $this->actor($request)), $request));
    }

    /** The thread the comment is in, as the agency reads it. */
    private function one(Wave $wave, WaveClientComment $row, Request $request, int $status = Response::HTTP_OK): JsonResponse
    {
        $root = $row->parent_id === null ? $row : WaveClientComment::query()->findOrFail($row->parent_id);
        $anchor = $this->anchorOf($root);
        /** @var User $user */
        $user = $request->user();
        $view = ClientCommentView::forItem($wave, $this->item($anchor), null, $user);
        $thread = collect($view['threads'])->firstWhere('id', $root->ulid);

        return response()->json(['data' => ['thread' => $thread, 'comment_id' => $row->ulid, 'counts' => $view['counts']]], $status);
    }

    /**
     * @param  array<string, mixed>  $anchor
     * @return array{kind: string, id: int, market_id: int|null, section: string|null}
     */
    private function item(array $anchor): array
    {
        return match (true) {
            $anchor['anchor_kind'] === 'section' => ['kind' => 'section', 'id' => 0, 'market_id' => $anchor['market_id'] === null ? null : (int) $anchor['market_id'], 'section' => (string) $anchor['section_key']],
            $anchor['concept_id'] !== null => ['kind' => 'concept', 'id' => (int) $anchor['concept_id'], 'market_id' => null, 'section' => null],
            $anchor['script_id'] !== null => ['kind' => 'script', 'id' => (int) $anchor['script_id'], 'market_id' => null, 'section' => null],
            default => ['kind' => 'creator', 'id' => (int) $anchor['wave_creator_id'], 'market_id' => null, 'section' => null],
        };
    }

    /** @return array<string, mixed> */
    private function anchorOf(WaveClientComment $c): array
    {
        return ['anchor_kind' => $c->anchor_kind, 'market_id' => $c->market_id, 'section_key' => $c->section_key, 'concept_id' => $c->concept_id, 'script_id' => $c->script_id, 'wave_creator_id' => $c->wave_creator_id];
    }

    /**
     * @param  array<string, mixed>  $in
     * @return array<string, mixed>
     */
    private function spec(array $in): array
    {
        $out = [];
        foreach (['kind', 'section', 'market', 'concept', 'creator', 'script', 'block_kind', 'block_ref', 'picture_kind', 'picture_ref'] as $k) {
            if (isset($in[$k]) && is_string($in[$k])) {
                $out[$k] = $in[$k];
            }
        }

        return $out;
    }

    /** @return array{body: string, request_id?: string} */
    private function body(Request $request): array
    {
        /** @var array{body: string, request_id?: string} */
        return Validator::make($request->all(), [
            'body' => ['required', 'string', 'max:4000'],
            'request_id' => ['sometimes', 'nullable', 'uuid'],
        ])->validate();
    }

    private function actor(Request $request): ClientActor
    {
        /** @var User $user */
        $user = $request->user();

        return ClientActor::agency($user);
    }

    /**
     * @template T of JsonResponse|Response
     *
     * @param  callable(): T  $do
     * @return T|JsonResponse
     */
    private function guard(Request $request, callable $do): JsonResponse|Response
    {
        try {
            return $do();
        } catch (StrategyRuleViolation $e) {
            return $this->refuse($request, $e);
        }
    }
}
