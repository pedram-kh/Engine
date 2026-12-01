<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Services;

use App\Core\Tenancy\CurrentAgencyRole;
use App\Modules\Agencies\Enums\AgencyRole;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Models\WaveClientComment;
use App\Modules\Waves\Models\Wave;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * PL-5.1 S8 (ruling 10, 13): the comment threads of ONE item (a concept, a creator, a script or a section) as the two audiences read
 * them. The list holds every thread written on the CURRENT copy or version (open and resolved) and the OPEN threads of an older one
 * (flagged `on_older`, with the number they were written on). A thread is a root comment and its replies, oldest first.
 *
 * The client's shape is an allow-list: an agency author is the FIRST WORD of the name plus the agency's name (never an email, a role
 * or an id); a client author is the person's name, or "a former client contact" once the person is gone; a deleted comment and a comment
 * whose text an admin removed carry no text and a state word. The agency's shape adds ids and who may do what.
 */
final class ClientCommentView
{
    public const string FORMER_CONTACT = 'A former client contact';

    /**
     * A box on one hook, line or picture lists only the threads that hang on it (the item-level list has them all). The counts follow.
     *
     * @param  array{threads: list<array<string, mixed>>, counts: array{open: int, resolved: int}}  $out
     * @param  array<string, mixed>  $spec  the request's anchor spec (kind, block_kind, block_ref, picture_kind, picture_ref)
     * @return array{threads: list<array<string, mixed>>, counts: array{open: int, resolved: int}}
     */
    public static function narrow(array $out, array $spec): array
    {
        $kind = (string) ($spec['kind'] ?? $spec['anchor_kind'] ?? '');
        if ($kind !== 'script_line' && $kind !== 'picture') {
            return $out;
        }
        $threads = array_values(array_filter($out['threads'], static function (array $t) use ($spec, $kind): bool {
            $a = (array) ($t['anchor'] ?? []);

            return $kind === 'script_line'
                ? ($a['block_kind'] ?? null) === ($spec['block_kind'] ?? '') && ($a['block_ref'] ?? null) === ($spec['block_ref'] ?? '')
                : ($a['picture_kind'] ?? null) === ($spec['picture_kind'] ?? '') && ($a['picture_ref'] ?? null) === ($spec['picture_ref'] ?? '');
        }));
        $resolved = count(array_filter($threads, static fn (array $t): bool => (bool) ($t['resolved'] ?? false)));

        return ['threads' => $threads, 'counts' => ['open' => count($threads) - $resolved, 'resolved' => $resolved]];
    }

    /**
     * @param  array{kind: string, id: int, market_id?: int|null, section?: string|null}  $item  kind concept|creator|script|section
     * @return array{threads: list<array<string, mixed>>, counts: array{open: int, resolved: int}}
     */
    public static function forItem(Wave $wave, array $item, ?int $personId, ?User $user): array
    {
        $q = WaveClientComment::query()->where('wave_id', $wave->id)->whereNull('parent_id')->orderBy('id');
        switch ($item['kind']) {
            case 'concept':
                $q->where('concept_id', $item['id']);
                $current = (int) (DB::table('wave_concept_versions')->where('concept_id', $item['id'])->max('number') ? DB::table('wave_concept_versions')->where('concept_id', $item['id'])->orderByDesc('number')->value('id') : 0);
                $versionCol = 'concept_version_id';
                break;
            case 'creator':
                $q->where('wave_creator_id', $item['id'])->where('anchor_kind', 'creator');
                $current = 0;
                $versionCol = null;
                break;
            case 'script':
                $q->where('script_id', $item['id']);
                $current = (int) (DB::table('wave_script_versions')->where('script_id', $item['id'])->max('id') ?? 0);
                $versionCol = 'script_version_id';
                break;
            default: // section
                $q->where('anchor_kind', 'section')->where('section_key', (string) ($item['section'] ?? ''));
                ($item['market_id'] ?? null) === null ? $q->whereNull('market_id') : $q->where('market_id', $item['market_id']);
                $current = 0;
                $versionCol = null;
        }

        $roots = $q->get();
        $replies = $roots->isEmpty() ? collect() : WaveClientComment::query()->whereIn('parent_id', $roots->pluck('id'))->orderBy('id')->get()->groupBy('parent_id');
        $every = new Collection($roots->all());
        foreach ($replies as $group) {
            foreach ($group as $reply) {
                $every->push($reply);
            }
        }
        $lookups = self::lookups($every, $wave);

        $threads = [];
        $open = 0;
        $resolved = 0;
        foreach ($roots as $root) {
            $olderVersion = $versionCol !== null && $root->getAttribute($versionCol) !== null && (int) $root->getAttribute($versionCol) !== $current;
            $isResolved = $root->resolved_at !== null;
            if ($olderVersion && $isResolved) {
                continue;
            }
            $isResolved ? $resolved++ : $open++;
            $threads[] = self::thread($root, $replies->get($root->id, collect())->all(), $lookups, $olderVersion, $personId, $user);
        }

        return ['threads' => $threads, 'counts' => ['open' => $open, 'resolved' => $resolved]];
    }

    /**
     * Open and resolved thread counts per item key of a wave, for the lists and the stepper (the agency) or the shared items (the person).
     *
     * @return array<string, array{open: int, resolved: int}> key "concept:<id>", "creator:<id>", "script:<id>", "section:<key>:<market id or 0>"
     */
    public static function countsByItem(int $waveId): array
    {
        $out = [];
        foreach (WaveClientComment::query()->where('wave_id', $waveId)->whereNull('parent_id')->get(['anchor_kind', 'section_key', 'market_id', 'concept_id', 'wave_creator_id', 'script_id', 'resolved_at']) as $r) {
            $key = match (true) {
                $r->anchor_kind === 'section' => 'section:'.$r->section_key.':'.(int) $r->market_id,
                $r->concept_id !== null => 'concept:'.$r->concept_id,
                $r->script_id !== null => 'script:'.$r->script_id,
                default => 'creator:'.$r->wave_creator_id,
            };
            $out[$key] ??= ['open' => 0, 'resolved' => 0];
            $out[$key][$r->resolved_at === null ? 'open' : 'resolved']++;
        }

        return $out;
    }

    /**
     * @param  list<WaveClientComment>  $replies
     * @param  array<string, mixed>  $l
     * @return array<string, mixed>
     */
    private static function thread(WaveClientComment $root, array $replies, array $l, bool $older, ?int $personId, ?User $user): array
    {
        $agencyView = $user !== null;
        $version = $root->concept_version_id !== null ? ($l['concept_numbers'][$root->concept_version_id] ?? null) : ($root->script_version_id !== null ? ($l['script_numbers'][$root->script_version_id] ?? null) : null);
        $comments = array_map(static fn (WaveClientComment $c): array => self::comment($c, $l, $personId, $user), [$root, ...$replies]);

        $anchor = [
            'kind' => (string) $root->anchor_kind,
            'block_kind' => $root->block_kind, 'block_ref' => $root->block_ref,
            'picture_kind' => $root->picture_kind, 'picture_ref' => $root->picture_ref,
        ];
        $thread = [
            'id' => $root->ulid,
            'anchor' => $anchor,
            'written_on' => $version,
            'on_older' => $older,
            'resolved' => $root->resolved_at !== null,
            'resolved_at' => $root->resolved_at?->toIso8601String(),
            'comments' => $comments,
            'can_resolve' => $agencyView || ($personId !== null && $root->client_person_id === $personId),
        ];
        if ($agencyView) {
            $thread['resolved_by'] = $root->resolved_by_kind;
        }

        return $thread;
    }

    /**
     * @param  array<string, mixed>  $l
     * @return array<string, mixed>
     */
    private static function comment(WaveClientComment $c, array $l, ?int $personId, ?User $user): array
    {
        $agencyView = $user !== null;
        $state = $c->deleted_at !== null ? 'deleted' : ($c->text_removed_at !== null ? 'removed_by_agency' : 'ok');
        $isAgency = $c->author_kind === 'agency';
        $mine = $agencyView ? ($isAgency && $c->author_user_id === $user->id) : (! $isAgency && $c->client_person_id !== null && $c->client_person_id === $personId);
        $hasReplies = $l['has_replies'][$c->id] ?? false;

        $author = $isAgency
            ? ($agencyView
                ? ['kind' => 'agency', 'name' => $l['users'][$c->author_user_id]['name'] ?? null, 'id' => $l['users'][$c->author_user_id]['ulid'] ?? null]
                : ['kind' => 'agency', 'name' => self::firstWord($l['users'][$c->author_user_id]['name'] ?? null), 'agency' => $l['agency']])
            : ['kind' => 'client', 'name' => $c->client_person_id === null ? self::FORMER_CONTACT : ($l['people'][$c->client_person_id] ?? self::FORMER_CONTACT)];

        $out = [
            'id' => $c->ulid,
            'author' => $author,
            'mine' => $mine,
            'state' => $state,
            'body' => $state === 'ok' ? $c->body : null,
            'is_reason' => (bool) $c->is_reason,
            'edited' => $c->edited_at !== null,
            'created_at' => $c->created_at?->toIso8601String(),
            'can_edit' => $mine && $state === 'ok' && ! $hasReplies,
            'can_delete' => $mine && $state !== 'deleted',
        ];
        if ($agencyView) {
            // Only an agency admin may take a client's words away (the policy and the service say the same): a button that is refused is not offered.
            $out['can_remove_text'] = $state === 'ok' && CurrentAgencyRole::for($user) === AgencyRole::AgencyAdmin;
        }

        return $out;
    }

    /**
     * @param  Collection<int, WaveClientComment>  $rows
     * @return array<string, mixed>
     */
    private static function lookups($rows, Wave $wave): array
    {
        $userIds = $rows->pluck('author_user_id')->filter()->unique()->all();
        $personIds = $rows->pluck('client_person_id')->filter()->unique()->all();
        $conceptVersions = $rows->pluck('concept_version_id')->filter()->unique()->all();
        $scriptVersions = $rows->pluck('script_version_id')->filter()->unique()->all();
        $parents = $rows->pluck('parent_id')->filter()->unique()->all();

        return [
            'users' => $userIds === [] ? [] : User::query()->whereIn('id', $userIds)->get(['id', 'ulid', 'name'])->keyBy('id')->map(static fn (User $u): array => ['ulid' => $u->ulid, 'name' => $u->name])->all(),
            'people' => $personIds === [] ? [] : DB::table('client_people')->whereIn('id', $personIds)->pluck('name', 'id')->map(static fn ($n): string => (string) $n)->all(),
            'concept_numbers' => $conceptVersions === [] ? [] : DB::table('wave_concept_versions')->whereIn('id', $conceptVersions)->pluck('number', 'id')->map(static fn ($n): int => (int) $n)->all(),
            'script_numbers' => $scriptVersions === [] ? [] : DB::table('wave_script_versions')->whereIn('id', $scriptVersions)->pluck('number', 'id')->map(static fn ($n): int => (int) $n)->all(),
            'has_replies' => array_fill_keys($parents, true),
            'agency' => (string) DB::table('agencies')->where('id', $wave->agency_id)->value('name'),
        ];
    }

    private static function firstWord(?string $name): string
    {
        $word = $name === null ? '' : (preg_split('/\s+/u', trim($name))[0] ?? '');

        return $word === '' ? 'The agency' : $word;
    }
}
