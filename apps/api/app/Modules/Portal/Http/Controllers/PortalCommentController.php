<?php

declare(strict_types=1);

namespace App\Modules\Portal\Http\Controllers;

use App\Core\Errors\ErrorResponse;
use App\Modules\Brands\Models\Brand;
use App\Modules\Portal\Http\PortalResponse;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Models\ClientSectionView;
use App\Modules\Portal\Services\SharedWaveView;
use App\Modules\Strategy\Models\WaveClientComment;
use App\Modules\Strategy\Services\ClientActor;
use App\Modules\Strategy\Services\ClientComments;
use App\Modules\Strategy\Services\ClientCommentService;
use App\Modules\Strategy\Services\ClientCommentView;
use App\Modules\Strategy\Services\StrategyRuleViolation;
use App\Modules\Waves\Models\Wave;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * What a signed-in person reads and writes as comments (PL-5.1 S8, rulings 10, 13, 16). The anchor is resolved through the person's OWN
 * agency and brand by the same rules as the reads ({@see SharedWaveView}); an unshared, unticked, foreign, missing or no-longer-shared
 * target, and a comment that is not in this wave or hangs on something no longer shared, is the ONE fixed 404 before the body is looked at.
 * Writes are POST only, behind a named rate limit, and safe to retry with a `request_id`. A write returns the one thread it touched (an
 * allow-list: see {@see ClientCommentView}); never an email, a role, an id of a user, or anything of the agency's notes.
 */
final class PortalCommentController
{
    public function __construct(private readonly SharedWaveView $view, private readonly ClientCommentService $comments) {}

    /** The threads of one item, with the open and resolved counts and what is new since the person's last visit. */
    public function index(Request $request, string $wave): JsonResponse
    {
        $w = $this->wave($request, $wave);
        $target = $w === null ? null : $this->resolve($w, $request->query());
        if ($w === null || $target === null) {
            return PortalResponse::notFound();
        }
        $person = $this->person($request);
        $out = ClientCommentView::narrow(ClientCommentView::forItem($w, $target['item'], $person->id, null), $request->query());
        $since = $this->lastVisit($person, $w);
        $out['threads'] = $this->flagNew($out['threads'], $since);

        return $this->json(['threads' => $out['threads'], 'counts' => $out['counts'], 'since' => $since?->toIso8601String()]);
    }

    public function store(Request $request, string $wave): JsonResponse
    {
        $w = $this->wave($request, $wave);
        $target = $w === null ? null : $this->resolve($w, $request->all());
        if ($w === null || $target === null) {
            return PortalResponse::notFound();
        }
        $data = $this->body($request);
        if ($data instanceof JsonResponse) {
            return $data;
        }
        $anchor = ClientComments::resolveAnchor($w, $target['spec']);
        if ($anchor === null || ! $this->sameVersion($target, $anchor)) {
            return PortalResponse::notFound();
        }

        return $this->guard($request, function () use ($w, $anchor, $data, $request): JsonResponse {
            $row = $this->comments->post($this->brand($request), $w, $anchor, $data['body'], $this->actor($request), $data['request_id']);

            return $this->thread($w, $row, $request, 201);
        });
    }

    public function reply(Request $request, string $wave, string $comment): JsonResponse
    {
        return $this->onComment($request, $wave, $comment, true, function (Wave $w, WaveClientComment $c, array $data) use ($request): JsonResponse {
            $row = $this->comments->reply($this->brand($request), $w, $c->ulid, $data['body'], $this->actor($request), $data['request_id']);

            return $this->thread($w, $row, $request, 201);
        });
    }

    public function update(Request $request, string $wave, string $comment): JsonResponse
    {
        return $this->onComment($request, $wave, $comment, true, function (Wave $w, WaveClientComment $c, array $data) use ($request): JsonResponse {
            return $this->thread($w, $this->comments->edit($this->brand($request), $w, $c->ulid, $data['body'], $this->actor($request)), $request);
        });
    }

    public function destroy(Request $request, string $wave, string $comment): JsonResponse
    {
        return $this->onComment($request, $wave, $comment, false, function (Wave $w, WaveClientComment $c) use ($request): JsonResponse {
            $this->comments->delete($this->brand($request), $w, $c->ulid, $this->actor($request));

            return $this->json(['deleted' => true]);
        });
    }

    public function resolveThread(Request $request, string $wave, string $comment): JsonResponse
    {
        return $this->onComment($request, $wave, $comment, false, function (Wave $w, WaveClientComment $c) use ($request): JsonResponse {
            return $this->thread($w, $this->comments->resolve($this->brand($request), $w, $c->ulid, $this->actor($request)), $request);
        });
    }

    public function reopen(Request $request, string $wave, string $comment): JsonResponse
    {
        return $this->onComment($request, $wave, $comment, false, function (Wave $w, WaveClientComment $c) use ($request): JsonResponse {
            return $this->thread($w, $this->comments->reopen($this->brand($request), $w, $c->ulid, $this->actor($request)), $request);
        });
    }

    /**
     * The common start of a write on an existing comment: the wave, the comment IN this wave, its target still shared (else the one 404),
     * then the body (when the action takes one), then the action.
     *
     * @param  callable(Wave, WaveClientComment, array<string, mixed>): JsonResponse  $do
     */
    private function onComment(Request $request, string $wave, string $comment, bool $takesBody, callable $do): JsonResponse
    {
        $w = $this->wave($request, $wave);
        $row = $w === null ? null : WaveClientComment::query()->where('wave_id', $w->id)->where('ulid', $comment)->first();
        if ($w === null || $row === null || ! $this->view->commentShared($w, $row)) {
            return PortalResponse::notFound();
        }
        $data = [];
        if ($takesBody) {
            $data = $this->body($request);
            if ($data instanceof JsonResponse) {
                return $data;
            }
        }

        return $this->guard($request, fn (): JsonResponse => $do($w, $row, $data));
    }

    /**
     * Turn the request's item into what the person may comment on, through the share rules. Returns the spec for the anchor resolver and
     * the item for the list, or null (the one 404).
     *
     * @param  array<string, mixed>  $in
     * @return array{spec: array<string, mixed>, item: array{kind: string, id: int, market_id: int|null, section: string|null}, version: array{kind: string, id: int}|null}|null
     */
    private function resolve(Wave $w, array $in): ?array
    {
        $str = static fn (string $k): string => isset($in[$k]) && is_string($in[$k]) ? $in[$k] : '';
        $kind = $str('kind');
        $market = $str('market');
        $base = [
            'block_kind' => $str('block_kind'), 'block_ref' => $str('block_ref'),
            'picture_kind' => $str('picture_kind'), 'picture_ref' => $str('picture_ref'),
        ];

        if ($kind === 'section') {
            $section = $str('section');
            if (! in_array($section, ['usps', 'personas', 'matrix'], true) || $this->view->sectionHash($w, $section, $section === 'usps' ? null : $market) === null) {
                return null;
            }
            $marketId = $section === 'usps' ? null : (int) DB::table('wave_markets')->where('wave_id', $w->id)->where('ulid', $market)->value('id');

            return ['spec' => ['kind' => 'section', 'section' => $section, 'market' => $section === 'usps' ? '' : $market], 'item' => ['kind' => 'section', 'id' => 0, 'market_id' => $marketId, 'section' => $section], 'version' => null];
        }

        $pictureOfConcept = $kind === 'picture' && $str('picture_kind') === 'concept';
        if ($kind === 'concept' || $pictureOfConcept) {
            $concept = $this->view->conceptTarget($w, $market, $str('concept'));

            return $concept === null ? null : ['spec' => ['kind' => $kind, 'concept' => $concept->ulid, ...$base], 'item' => ['kind' => 'concept', 'id' => $concept->id, 'market_id' => null, 'section' => null], 'version' => null];
        }
        if ($kind === 'creator') {
            $slot = $this->view->creatorTarget($w, $market, $str('creator'));

            return $slot === null ? null : ['spec' => ['kind' => 'creator', 'creator' => $slot->ulid], 'item' => ['kind' => 'creator', 'id' => $slot->id, 'market_id' => null, 'section' => null], 'version' => null];
        }
        if (in_array($kind, ['script', 'script_line'], true) || ($kind === 'picture' && $str('picture_kind') === 'script')) {
            $t = $this->view->scriptTarget($w, $market, $str('creator'), $str('script'));

            return $t === null ? null : ['spec' => ['kind' => $kind, 'script' => $t[0]->ulid, ...$base], 'item' => ['kind' => 'script', 'id' => $t[0]->id, 'market_id' => null, 'section' => null], 'version' => ['kind' => 'script', 'id' => $t[1]->id]];
        }

        return null;
    }

    /** The comment must be written on the version the person was SHOWN (the latest sent one): a draft newer than that is not theirs to see. */
    private function sameVersion(array $target, array $anchor): bool
    {
        return $target['version'] === null || (int) ($anchor['script_version_id'] ?? 0) === $target['version']['id'];
    }

    /**
     * @param  list<array<string, mixed>>  $threads
     * @return list<array<string, mixed>>
     */
    private function flagNew(array $threads, ?\DateTimeInterface $since): array
    {
        foreach ($threads as $i => $t) {
            foreach ($t['comments'] as $j => $c) {
                $threads[$i]['comments'][$j]['new'] = $since !== null && ! $c['mine'] && $c['created_at'] !== null && strtotime((string) $c['created_at']) > $since->getTimestamp();
            }
        }

        return $threads;
    }

    /** The last time this person read anything of this wave (before this request is recorded). */
    private function lastVisit(ClientPerson $person, Wave $wave): ?Carbon
    {
        $max = ClientSectionView::query()->where('client_person_id', $person->id)->where('wave_id', $wave->id)->max('last_seen_at');

        return $max === null ? null : Carbon::parse((string) $max);
    }

    private function thread(Wave $w, WaveClientComment $row, Request $request, int $status = 200): JsonResponse
    {
        $root = $row->parent_id === null ? $row : WaveClientComment::query()->findOrFail($row->parent_id);
        $anchor = ['anchor_kind' => $root->anchor_kind, 'market_id' => $root->market_id, 'section_key' => $root->section_key, 'concept_id' => $root->concept_id, 'script_id' => $root->script_id, 'wave_creator_id' => $root->wave_creator_id];
        $item = match (true) {
            $anchor['anchor_kind'] === 'section' => ['kind' => 'section', 'id' => 0, 'market_id' => $anchor['market_id'], 'section' => (string) $anchor['section_key']],
            $anchor['concept_id'] !== null => ['kind' => 'concept', 'id' => (int) $anchor['concept_id'], 'market_id' => null, 'section' => null],
            $anchor['script_id'] !== null => ['kind' => 'script', 'id' => (int) $anchor['script_id'], 'market_id' => null, 'section' => null],
            default => ['kind' => 'creator', 'id' => (int) $anchor['wave_creator_id'], 'market_id' => null, 'section' => null],
        };
        $view = ClientCommentView::forItem($w, $item, $this->person($request)->id, null);

        return $this->json(['thread' => collect($view['threads'])->firstWhere('id', $root->ulid), 'comment_id' => $row->ulid, 'counts' => $view['counts']], $status);
    }

    /** @param  array<string, mixed>  $data */
    private function json(array $data, int $status = 200): JsonResponse
    {
        return new JsonResponse(['data' => $data], $status, ['Cache-Control' => PortalResponse::NO_STORE]);
    }

    /** @return array{body: string, request_id: string|null}|JsonResponse */
    private function body(Request $request): array|JsonResponse
    {
        $v = Validator::make($request->all(), [
            'body' => ['required', 'string', 'max:4000'],
            'request_id' => ['required', 'uuid'],
        ]);
        if ($v->fails()) {
            return ErrorResponse::single($request, 422, 'validation_failed', 'The request is not valid.', meta: ['fields' => array_keys($v->errors()->messages())], headers: ['Cache-Control' => PortalResponse::NO_STORE]);
        }

        /** @var array{body: string, request_id: string|null} */
        return $v->validated();
    }

    /** @param  callable(): JsonResponse  $do */
    private function guard(Request $request, callable $do): JsonResponse
    {
        try {
            return $do();
        } catch (StrategyRuleViolation $e) {
            if ($e->status === 404) {
                return PortalResponse::notFound();
            }

            return ErrorResponse::single($request, $e->status, $e->errorCode, $e->getMessage(), meta: $e->meta, headers: ['Cache-Control' => PortalResponse::NO_STORE]);
        }
    }

    private function person(Request $request): ClientPerson
    {
        $person = $request->attributes->get('client_person');
        if (! $person instanceof ClientPerson) {
            abort(401);
        }

        return $person;
    }

    private function actor(Request $request): ClientActor
    {
        $p = $this->person($request);

        return ClientActor::client($p->id, $p);
    }

    private function brand(Request $request): Brand
    {
        return Brand::query()->findOrFail($this->person($request)->brand_id);
    }

    private function wave(Request $request, string $ulid): ?Wave
    {
        $p = $this->person($request);

        return $this->view->findWave($ulid, $p->agency_id, $p->brand_id);
    }
}
