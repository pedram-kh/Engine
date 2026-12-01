<?php

declare(strict_types=1);

namespace App\Modules\Portal\Services;

use App\Modules\Strategy\Models\WaveClientAnswer;
use App\Modules\Strategy\Services\ClientCommentView;
use App\Modules\Waves\Models\Wave;
use Illuminate\Support\Facades\DB;

/**
 * PL-5.1 S11: what the brand's people read about ONE item besides its content: their own latest answer, the history of answers as a
 * client may see it, and the open and resolved comment counts. Every key is named in the exact-fields tests.
 *
 * - `answer`: the signed-in person's own latest answer on the item (null when none, when it was undone, or in the agency's preview).
 * - `history`: the answers on the item, newest first, at most {@see self::HISTORY}; `by` is the allow-list: a client person (their name,
 *   or "A former client contact"; `mine` marks the reader) or an agency user as the FIRST WORD of the name plus the agency's name,
 *   never an email, a role or an id. The reason an answer carries is a comment of the thread, not a field here.
 * - `comments`: `{open, resolved}` thread counts for the item.
 */
final class PortalItemFacts
{
    public const int HISTORY = 20;

    /**
     * @param  array{kind: string, id: int, market_id?: int|null, section?: string|null}  $item  kind concept|creator|script|section
     * @return array{answer: array<string, mixed>|null, history: list<array<string, mixed>>, comments: array{open: int, resolved: int}}
     */
    public static function of(Wave $wave, array $item, ?int $personId): array
    {
        $q = WaveClientAnswer::query()->where('wave_id', $wave->id)->where('subject_kind', $item['kind']);
        match ($item['kind']) {
            'concept' => $q->where('concept_id', $item['id']),
            'creator' => $q->where('wave_creator_id', $item['id']),
            'script' => $q->where('script_id', $item['id']),
            default => $q->where('section_key', (string) ($item['section'] ?? ''))->when(($item['market_id'] ?? null) === null, static fn ($w) => $w->whereNull('market_id'), static fn ($w) => $w->where('market_id', $item['market_id'])),
        };
        $rows = $q->orderByDesc('id')->limit(self::HISTORY)->get();

        $people = DB::table('client_people')->whereIn('id', $rows->pluck('client_person_id')->filter()->unique())->pluck('name', 'id');
        $users = DB::table('users')->whereIn('id', $rows->pluck('recorded_by_user_id')->filter()->unique())->pluck('name', 'id');
        $agency = (string) DB::table('agencies')->where('id', $wave->agency_id)->value('name');
        $copies = DB::table('wave_concept_versions')->whereIn('id', $rows->pluck('concept_version_id')->filter()->unique())->pluck('number', 'id');
        $versions = DB::table('wave_script_versions')->whereIn('id', $rows->pluck('script_version_id')->filter()->unique())->pluck('number', 'id');

        $history = [];
        $own = null;
        foreach ($rows as $r) {
            $mine = $personId !== null && $r->by_kind === WaveClientAnswer::BY_CLIENT && (int) $r->client_person_id === $personId;
            $entry = [
                'status' => (string) $r->status,
                'answered_at' => $r->answered_at->toIso8601String(),
                'copy' => $r->concept_version_id !== null ? (isset($copies[$r->concept_version_id]) ? (int) $copies[$r->concept_version_id] : null) : (isset($versions[$r->script_version_id]) ? (int) $versions[$r->script_version_id] : null),
                'by' => $r->by_kind === WaveClientAnswer::BY_CLIENT
                    ? ['kind' => 'client', 'name' => $r->client_person_id === null ? ClientCommentView::FORMER_CONTACT : (string) ($people[$r->client_person_id] ?? ClientCommentView::FORMER_CONTACT), 'mine' => $mine, 'agency' => null]
                    : ['kind' => 'agency', 'name' => self::firstWord($users[$r->recorded_by_user_id] ?? null), 'mine' => false, 'agency' => $agency],
            ];
            $history[] = $entry;
            if ($own === null && $mine) {
                $own = $entry;
            }
        }

        return [
            'answer' => $own === null || $own['status'] === 'withdrawn' ? null : ['status' => $own['status'], 'answered_at' => $own['answered_at'], 'copy' => $own['copy']],
            'history' => $history,
            'comments' => self::commentCounts($wave, $item),
        ];
    }

    /**
     * @param  array{kind: string, id: int, market_id?: int|null, section?: string|null}  $item
     * @return array{open: int, resolved: int}
     */
    private static function commentCounts(Wave $wave, array $item): array
    {
        $q = DB::table('wave_client_comments')->where('wave_id', $wave->id)->whereNull('parent_id');
        match ($item['kind']) {
            'concept' => $q->where('concept_id', $item['id']),
            'creator' => $q->where('anchor_kind', 'creator')->where('wave_creator_id', $item['id']),
            'script' => $q->where('script_id', $item['id']),
            default => $q->where('anchor_kind', 'section')->where('section_key', (string) ($item['section'] ?? ''))->when(($item['market_id'] ?? null) === null, static fn ($w) => $w->whereNull('market_id'), static fn ($w) => $w->where('market_id', $item['market_id'])),
        };
        $resolved = (clone $q)->whereNotNull('resolved_at')->count();
        $total = (clone $q)->count();

        return ['open' => $total - $resolved, 'resolved' => $resolved];
    }

    private static function firstWord(?string $name): string
    {
        $word = $name === null ? '' : (preg_split('/\s+/u', trim($name))[0] ?? '');

        return $word === '' ? 'The agency' : $word;
    }
}
