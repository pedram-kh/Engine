<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Services;

use App\Core\Tenancy\CurrentAgencyRole;
use App\Modules\Agencies\Enums\AgencyRole;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Facades\Audit;
use App\Modules\Strategy\Models\WaveClientComment;
use App\Modules\Strategy\Models\WaveConcept;
use App\Modules\Strategy\Models\WaveConceptVersionImage;
use App\Modules\Strategy\Models\WaveCreator;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Strategy\Models\WaveScriptVersion;
use App\Modules\Strategy\Models\WaveScriptVersionImage;
use App\Modules\Waves\Models\Wave;
use App\Modules\Waves\Models\WaveMarket;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * PL-5.1 (S8, rulings 10 and 11): the comments between the brand's people and the agency.
 *
 * - An anchor is one of: a section (usps, personas, matrix), a concept, a creator, a script, a script line (a hook or a line of the
 *   latest sent version) or a picture (a concept copy image or a script version image). A comment carries the copy or version it was
 *   written on; the open comments of an older one are still listed from the newer.
 * - Depth one: a reply points at a root comment of the same anchor. A reply on a resolved thread reopens it.
 * - Resolve and reopen: any agency user, or the person who wrote the thread's first comment.
 * - Edit and delete: the author only, edit while nothing replied; a delete with replies leaves "Comment removed".
 * - "Remove text": an admin blanks one comment's text ("removed by the agency"); the row and the thread stay.
 * - A request id makes a post safe to retry. Plain text, 1 to 1000 characters ({@see CommentText}).
 * Audit: ids and words only; never the text.
 */
final class ClientComments
{
    public const int THREADS_PER_ANCHOR = 100;

    public const int REPLIES_PER_THREAD = 50;

    /**
     * Resolve an anchor spec to the columns (inside the wave; null when the thing is not in this wave or does not exist).
     *
     * @param  array<string, mixed>  $spec  kind, and by kind: section+market, concept, creator, script, script+block_kind+block_ref, picture_kind+concept|script+picture_ref
     * @return array<string, mixed>|null
     */
    public static function resolveAnchor(Wave $wave, array $spec): ?array
    {
        $kind = (string) ($spec['kind'] ?? '');
        $base = ['anchor_kind' => $kind, 'market_id' => null, 'section_key' => null, 'concept_id' => null, 'wave_creator_id' => null, 'script_id' => null,
            'concept_version_id' => null, 'script_version_id' => null, 'block_kind' => null, 'block_ref' => null, 'picture_kind' => null, 'picture_ref' => null];

        switch ($kind) {
            case 'section':
                $key = (string) ($spec['section'] ?? '');
                if (! in_array($key, ['usps', 'personas', 'matrix'], true)) {
                    return null;
                }
                $marketId = null;
                if ($key !== 'usps') {
                    $market = WaveMarket::query()->where('wave_id', $wave->id)->where('ulid', (string) ($spec['market'] ?? ''))->first();
                    if ($market === null) {
                        return null;
                    }
                    $marketId = $market->id;
                }

                return [...$base, 'section_key' => $key, 'market_id' => $marketId];
            case 'concept':
                $concept = WaveConcept::query()->where('wave_id', $wave->id)->where('ulid', (string) ($spec['concept'] ?? ''))->first();

                return $concept === null ? null : [...$base, 'concept_id' => $concept->id, 'market_id' => $concept->market_id,
                    'concept_version_id' => ConceptVersions::latest($concept)?->id];
            case 'creator':
                $slot = WaveCreator::query()->where('wave_id', $wave->id)->where('ulid', (string) ($spec['creator'] ?? ''))->first();

                return $slot === null ? null : [...$base, 'wave_creator_id' => $slot->id, 'market_id' => $slot->market_id];
            case 'script':
            case 'script_line':
                $script = WaveScript::query()->where('wave_id', $wave->id)->where('ulid', (string) ($spec['script'] ?? ''))->first();
                if ($script === null) {
                    return null;
                }
                $version = WaveScriptVersion::query()->where('script_id', $script->id)->orderByDesc('number')->first();
                $row = [...$base, 'script_id' => $script->id, 'market_id' => $script->market_id, 'script_version_id' => $version?->id];
                if ($kind === 'script') {
                    return $row;
                }
                $blockKind = (string) ($spec['block_kind'] ?? '');
                $ref = (string) ($spec['block_ref'] ?? '');
                $list = $blockKind === 'hook' ? 'hooks' : ($blockKind === 'line' ? 'lines' : null);
                if ($version === null || $list === null || $ref === '' || ! in_array($ref, array_map(static fn ($b): string => (string) ($b['ref'] ?? ''), (array) ($version->content[$list] ?? [])), true)) {
                    return null;
                }

                return [...$row, 'block_kind' => $blockKind, 'block_ref' => $ref];
            case 'picture':
                $pictureKind = (string) ($spec['picture_kind'] ?? '');
                $ref = (string) ($spec['picture_ref'] ?? '');
                if ($pictureKind === 'concept') {
                    $concept = WaveConcept::query()->where('wave_id', $wave->id)->where('ulid', (string) ($spec['concept'] ?? ''))->first();
                    $version = $concept === null ? null : ConceptVersions::latest($concept);
                    if ($concept === null || $version === null || ! WaveConceptVersionImage::query()->where('version_id', $version->id)->where('image_ulid', $ref)->exists()) {
                        return null;
                    }

                    return [...$base, 'concept_id' => $concept->id, 'market_id' => $concept->market_id, 'concept_version_id' => $version->id, 'picture_kind' => 'concept', 'picture_ref' => $ref];
                }
                if ($pictureKind === 'script') {
                    $script = WaveScript::query()->where('wave_id', $wave->id)->where('ulid', (string) ($spec['script'] ?? ''))->first();
                    $version = $script === null ? null : WaveScriptVersion::query()->where('script_id', $script->id)->orderByDesc('number')->first();
                    if ($script === null || $version === null || ! WaveScriptVersionImage::query()->where('version_id', $version->id)->where('ulid', $ref)->exists()) {
                        return null;
                    }

                    return [...$base, 'script_id' => $script->id, 'market_id' => $script->market_id, 'script_version_id' => $version->id, 'picture_kind' => 'script', 'picture_ref' => $ref];
                }

                return null;
            default:
                return null;
        }
    }

    /**
     * Write a comment or a reply. Call inside the wave's transaction (the caller holds the wave lock). Returns the row, or the
     * earlier row when the request id was already used (a retry).
     *
     * @param  array<string, mixed>|null  $anchor  resolved ({@see self::resolveAnchor()}); null for a reply (it takes its parent's)
     */
    public static function post(Wave $locked, ?array $anchor, string $body, ClientActor $actor, ?WaveClientComment $parent = null, ?string $requestId = null, bool $isReason = false): WaveClientComment
    {
        if ($requestId !== null) {
            $q = WaveClientComment::query()->where('request_id', $requestId);
            $q = $actor->isClient() ? $q->where('client_person_id', $actor->personId) : $q->where('author_user_id', $actor->user?->id);
            $earlier = $q->first();
            if ($earlier !== null) {
                return $earlier;
            }
        }

        if ($parent !== null) {
            if ($parent->parent_id !== null || $parent->wave_id !== $locked->id) {
                throw StrategyRuleViolation::conflict404();
            }
            if (WaveClientComment::query()->where('parent_id', $parent->id)->count() >= self::REPLIES_PER_THREAD) {
                throw StrategyRuleViolation::commentLimit();
            }
            $anchor = self::anchorOf($parent);
        } else {
            if ($anchor === null) {
                throw StrategyRuleViolation::conflict404();
            }
            $same = WaveClientComment::query()->where('wave_id', $locked->id)->whereNull('parent_id')->where('anchor_kind', $anchor['anchor_kind']);
            foreach (['section_key', 'concept_id', 'wave_creator_id', 'script_id', 'block_ref', 'picture_ref', 'market_id'] as $col) {
                $anchor[$col] === null ? $same->whereNull($col) : $same->where($col, $anchor[$col]);
            }
            if ($same->count() >= self::THREADS_PER_ANCHOR) {
                throw StrategyRuleViolation::commentLimit();
            }
        }

        $row = new WaveClientComment;
        $row->put([
            ...$anchor,
            'agency_id' => $locked->agency_id, 'brand_id' => $locked->brand_id, 'wave_id' => $locked->id, 'parent_id' => $parent?->id,
            'author_kind' => $actor->isClient() ? 'client' : 'agency',
            'client_person_id' => $actor->isClient() ? $actor->personId : null,
            'author_user_id' => $actor->isClient() ? null : $actor->user?->id,
            'is_reason' => $isReason, 'body' => $body, 'request_id' => $requestId,
        ]);

        if ($parent !== null && $parent->resolved_at !== null && $actor->isClient()) {
            self::reopenRow($parent);
        }

        [$who, $type] = $actor->auditActor();
        Audit::log(
            action: AuditAction::WaveClientCommentPosted,
            actor: $who,
            actorType: $type,
            subject: $row,
            agencyId: $locked->agency_id,
            metadata: ['wave' => $locked->ulid, 'comment' => $row->ulid, 'anchor' => (string) $row->anchor_kind, 'parent' => $parent?->ulid, 'has_reason' => $isReason],
        );

        return $row;
    }

    public static function edit(Wave $locked, WaveClientComment $comment, string $body, ClientActor $actor): WaveClientComment
    {
        if (! self::isAuthor($comment, $actor) || $comment->deleted_at !== null || $comment->text_removed_at !== null
            || WaveClientComment::query()->where('parent_id', $comment->id)->exists()) {
            throw StrategyRuleViolation::conflict404();
        }
        $comment->put(['body' => $body, 'edited_at' => now()]);
        self::audit(AuditAction::WaveClientCommentEdited, $locked, $comment, $actor);

        return $comment;
    }

    /** The author deletes: the row goes, or stays as "Comment removed" when something replied. */
    public static function delete(Wave $locked, WaveClientComment $comment, ClientActor $actor): void
    {
        if (! self::isAuthor($comment, $actor)) {
            throw StrategyRuleViolation::conflict404();
        }
        self::audit(AuditAction::WaveClientCommentDeleted, $locked, $comment, $actor);
        if (WaveClientComment::query()->where('parent_id', $comment->id)->exists()) {
            $comment->put(['body' => null, 'deleted_at' => now()]);

            return;
        }
        $comment->delete();
    }

    public static function resolve(Wave $locked, WaveClientComment $comment, ClientActor $actor): WaveClientComment
    {
        $root = $comment->parent_id === null ? $comment : WaveClientComment::query()->findOrFail($comment->parent_id);
        if (! $actor->isClient() || self::isAuthor($root, $actor)) {
            if ($root->resolved_at === null) {
                $root->put([
                    'resolved_at' => now(), 'resolved_by_kind' => $actor->isClient() ? 'client' : 'agency',
                    'resolved_by_person_id' => $actor->isClient() ? $actor->personId : null, 'resolved_by_user_id' => $actor->isClient() ? null : $actor->user?->id,
                ]);
                self::audit(AuditAction::WaveClientCommentResolved, $locked, $root, $actor);
            }

            return $root;
        }
        throw StrategyRuleViolation::conflict404();
    }

    public static function reopen(Wave $locked, WaveClientComment $comment, ClientActor $actor): WaveClientComment
    {
        $root = $comment->parent_id === null ? $comment : WaveClientComment::query()->findOrFail($comment->parent_id);
        if (! $actor->isClient() || self::isAuthor($root, $actor)) {
            if ($root->resolved_at !== null) {
                self::reopenRow($root);
                self::audit(AuditAction::WaveClientCommentReopened, $locked, $root, $actor);
            }

            return $root;
        }
        throw StrategyRuleViolation::conflict404();
    }

    /** An admin blanks the text of one comment ("removed by the agency"); the row and the thread stay. */
    public static function removeText(Wave $locked, WaveClientComment $comment, ClientActor $actor): WaveClientComment
    {
        if ($actor->isClient() || $actor->user === null || CurrentAgencyRole::for($actor->user) !== AgencyRole::AgencyAdmin) {
            throw StrategyRuleViolation::conflict404();
        }
        $comment->put(['body' => null, 'text_removed_at' => now(), 'text_removed_by_user_id' => $actor->user->id]);
        self::audit(AuditAction::WaveClientCommentTextRemoved, $locked, $comment, $actor);

        return $comment;
    }

    /**
     * Open and resolved thread counts per anchor kind for a wave (a root comment is a thread).
     *
     * @return array{open: int, resolved: int}
     */
    public static function counts(int $waveId, ?string $anchorKind = null, ?int $subjectId = null): array
    {
        $q = WaveClientComment::query()->where('wave_id', $waveId)->whereNull('parent_id');
        if ($anchorKind !== null) {
            $q->where('anchor_kind', $anchorKind);
        }
        $rows = $q->toBase()->selectRaw('(resolved_at is not null) as r, count(*) as n')->groupBy(DB::raw('(resolved_at is not null)'))->get();
        $open = 0;
        $resolved = 0;
        foreach ($rows as $row) {
            ((bool) $row->r) ? $resolved += (int) $row->n : $open += (int) $row->n;
        }

        return ['open' => $open, 'resolved' => $resolved];
    }

    /**
     * Every comment of a wave (roots and replies), oldest first.
     *
     * @return Collection<int, WaveClientComment>
     */
    public static function forWave(int $waveId): Collection
    {
        return WaveClientComment::query()->where('wave_id', $waveId)->orderBy('id')->get();
    }

    private static function isAuthor(WaveClientComment $comment, ClientActor $actor): bool
    {
        return $actor->isClient()
            ? $comment->author_kind === 'client' && $comment->client_person_id !== null && $comment->client_person_id === $actor->personId
            : $comment->author_kind === 'agency' && $comment->author_user_id !== null && $comment->author_user_id === $actor->user?->id;
    }

    private static function reopenRow(WaveClientComment $root): void
    {
        $root->put(['resolved_at' => null, 'resolved_by_kind' => null, 'resolved_by_person_id' => null, 'resolved_by_user_id' => null]);
    }

    /** @return array<string, mixed> */
    private static function anchorOf(WaveClientComment $c): array
    {
        $out = [];
        foreach (['anchor_kind', 'market_id', 'section_key', 'concept_id', 'wave_creator_id', 'script_id', 'concept_version_id', 'script_version_id', 'block_kind', 'block_ref', 'picture_kind', 'picture_ref'] as $col) {
            $out[$col] = $c->getAttribute($col);
        }

        return $out;
    }

    private static function audit(AuditAction $action, Wave $locked, WaveClientComment $comment, ClientActor $actor): void
    {
        [$who, $type] = $actor->auditActor();
        Audit::log(
            action: $action,
            actor: $who,
            actorType: $type,
            subject: $comment,
            agencyId: $locked->agency_id,
            metadata: ['wave' => $locked->ulid, 'comment' => $comment->ulid, 'anchor' => (string) $comment->anchor_kind],
        );
    }
}
