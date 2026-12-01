<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Services;

use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Enums\ConceptStatus;
use App\Modules\Strategy\Enums\CreatorDecisionStatus;
use App\Modules\Strategy\Models\WaveClientAnswer;
use App\Modules\Strategy\Models\WaveConceptDecision;
use App\Modules\Strategy\Models\WaveCreatorDecision;
use App\Modules\Strategy\Models\WaveScriptDecision;
use App\Modules\Waves\Models\WaveMarket;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\DB;

/**
 * PL-5.1 (S2, ruling 17): the ONE reader of what the client decided. Every file that read a decision table before calls here (an
 * architecture test pins that nothing else names the three decision models). The three legacy decision tables are read IN PLACE
 * together with the answers table; no data is moved. Per subject, once the answers table has a row the answers table decides and the
 * legacy rows are history only; before that the legacy rows decide.
 *
 * A row of the answers table comes back SHAPED LIKE a legacy decision row (status, client name, note, comment, recorded at, recorded by,
 * source) so no existing caller changes. Extra attributes carry what is new: `by_kind` (`client`, `agency_on_behalf` or `legacy`),
 * `behalf_reason`, `answer_status` (the raw status, `withdrawn` included) and `copy` (the concept copy or script version number).
 * The mapped rows are never saved.
 *
 * Rules built in: an undo (`withdrawn`) is no current decision for a concept or script (they read as awaiting / client review) and a
 * history entry; for a creator it is the newest answer with the status `withdrawn` (the board rule needs to see it). Only an answer on
 * the NEWEST concept copy counts as the concept's current decision (D1); a script's current decision belongs to one version (D4).
 */
final class ClientAnswers
{
    // ---- the answers table: current answer of a subject (raw rows) ----

    public static function currentConceptAnswer(int $conceptId, int $versionId): ?WaveClientAnswer
    {
        return WaveClientAnswer::query()->where('subject_kind', 'concept')->where('concept_id', $conceptId)->where('concept_version_id', $versionId)->orderByDesc('id')->first();
    }

    public static function currentCreatorAnswer(int $slotId): ?WaveClientAnswer
    {
        return WaveClientAnswer::query()->where('subject_kind', 'creator')->where('wave_creator_id', $slotId)->orderByDesc('id')->first();
    }

    public static function currentScriptAnswer(int $versionId): ?WaveClientAnswer
    {
        return WaveClientAnswer::query()->where('subject_kind', 'script')->where('script_version_id', $versionId)->orderByDesc('id')->first();
    }

    public static function currentSectionAnswer(int $waveId, string $section, ?int $marketId): ?WaveClientAnswer
    {
        $q = WaveClientAnswer::query()->where('subject_kind', 'section')->where('wave_id', $waveId)->where('section_key', $section);
        $marketId === null ? $q->whereNull('market_id') : $q->where('market_id', $marketId);

        return $q->orderByDesc('id')->first();
    }

    // ---- concepts ----

    /**
     * The current decision of each concept, keyed by concept id (a concept with none is absent).
     *
     * @param  list<int>  $conceptIds
     * @return array<int, WaveConceptDecision>
     */
    public static function conceptLatest(array $conceptIds): array
    {
        if ($conceptIds === []) {
            return [];
        }
        $out = [];
        $hasNew = WaveClientAnswer::query()->where('subject_kind', 'concept')->whereIn('concept_id', $conceptIds)->distinct()->pluck('concept_id')->map(static fn ($v): int => (int) $v)->all();
        $legacyIds = array_values(array_diff($conceptIds, $hasNew));
        if ($legacyIds !== []) {
            foreach (WaveConceptDecision::query()
                ->whereIn('id', static fn ($q) => $q->from('wave_concept_decisions')->selectRaw('max(id)')->whereIn('concept_id', $legacyIds)->groupBy('concept_id'))
                ->with('recordedBy:id,ulid,name')->get() as $d) {
                $out[(int) $d->concept_id] = self::legacyConcept($d);
            }
        }
        if ($hasNew !== []) {
            $copies = ConceptVersions::latestOf($hasNew);
            $rows = WaveClientAnswer::query()->where('subject_kind', 'concept')->whereIn('concept_id', $hasNew)->orderBy('id')->get();
            $newest = [];
            foreach ($rows as $r) {
                $copy = $copies[(int) $r->concept_id] ?? null;
                if ($copy !== null && (int) $r->concept_version_id === (int) $copy->id) {
                    $newest[(int) $r->concept_id] = $r;
                }
            }
            $mapped = self::mapConcepts(array_values($newest));
            foreach ($newest as $conceptId => $row) {
                if ($row->status !== 'withdrawn') {
                    $out[$conceptId] = $mapped[$row->id];
                }
            }
        }

        return $out;
    }

    public static function conceptNewest(int $conceptId): ?WaveConceptDecision
    {
        return self::conceptLatest([$conceptId])[$conceptId] ?? null;
    }

    /** @return Collection<int, WaveConceptDecision> newest first */
    public static function conceptHistory(int $conceptId): Collection
    {
        $rows = WaveClientAnswer::query()->where('subject_kind', 'concept')->where('concept_id', $conceptId)->orderBy('id')->get();
        $mapped = self::mapConcepts(array_values($rows->all()));
        $all = array_values(WaveConceptDecision::query()->where('concept_id', $conceptId)->with('recordedBy:id,ulid,name')->orderBy('id')->get()
            ->map(static fn (WaveConceptDecision $d): WaveConceptDecision => self::legacyConcept($d))->all());
        foreach ($rows as $r) {
            $all[] = $mapped[$r->id];
        }

        return new Collection(self::newestFirst($all));
    }

    /** Hard-delete every decision of a concept (the concept itself is being deleted). */
    public static function conceptPurge(int $conceptId): int
    {
        return WaveConceptDecision::query()->where('concept_id', $conceptId)->delete();
    }

    // ---- creators ----

    /** The newest decision of a slot, an undo included (status `withdrawn`). */
    public static function creatorNewest(int $slotId): ?WaveCreatorDecision
    {
        $new = WaveClientAnswer::query()->where('subject_kind', 'creator')->where('wave_creator_id', $slotId)->orderByDesc('id')->first();
        if ($new !== null) {
            return self::mapCreators([$new])[$new->id];
        }

        return WaveCreatorDecision::query()->where('wave_creator_id', $slotId)->orderByDesc('id')->first();
    }

    /** @return Collection<int, WaveCreatorDecision> newest first */
    public static function creatorHistory(int $slotId): Collection
    {
        return self::mergeCreators(
            array_values(WaveCreatorDecision::query()->where('wave_creator_id', $slotId)->with('recordedBy:id,name')->get()->all()),
            array_values(WaveClientAnswer::query()->where('subject_kind', 'creator')->where('wave_creator_id', $slotId)->orderBy('id')->get()->all()),
        );
    }

    /**
     * Every decision of the wave, newest first, grouped by slot id.
     *
     * @return SupportCollection<int, Collection<int, WaveCreatorDecision>>
     */
    public static function creatorHistoryByWave(int $waveId): SupportCollection
    {
        $legacy = WaveCreatorDecision::query()->where('wave_id', $waveId)->with('recordedBy:id,name')->get();
        $new = WaveClientAnswer::query()->where('subject_kind', 'creator')->where('wave_id', $waveId)->orderBy('id')->get();
        $bySlot = [];
        foreach ($legacy as $d) {
            $bySlot[(int) $d->wave_creator_id]['legacy'][] = $d;
        }
        foreach ($new as $a) {
            $bySlot[(int) $a->wave_creator_id]['new'][] = $a;
        }
        $out = new SupportCollection;
        foreach ($bySlot as $slotId => $parts) {
            $out->put($slotId, self::mergeCreators($parts['legacy'] ?? [], $parts['new'] ?? []));
        }

        return $out;
    }

    /**
     * Whether the newest decision of each slot of the wave is "approved", keyed by slot id.
     *
     * @return array<int, bool>
     */
    public static function creatorApprovedByWave(int $waveId): array
    {
        $approved = [];
        foreach (WaveCreatorDecision::query()->where('wave_id', $waveId)->orderBy('id')->get(['wave_creator_id', 'status']) as $d) {
            $approved[(int) $d->wave_creator_id] = $d->status->value === 'approved';
        }
        // The answers table decides once a slot has a row there.
        foreach (WaveClientAnswer::query()->where('subject_kind', 'creator')->where('wave_id', $waveId)->orderBy('id')->get(['wave_creator_id', 'status']) as $a) {
            $approved[(int) $a->wave_creator_id] = $a->status === 'approved';
        }

        return $approved;
    }

    public static function creatorPurge(int $slotId): int
    {
        return WaveCreatorDecision::query()->where('wave_creator_id', $slotId)->delete()
            + WaveClientAnswer::query()->where('subject_kind', 'creator')->where('wave_creator_id', $slotId)->delete();
    }

    // ---- scripts ----

    public static function scriptNewestOfVersion(int $versionId): ?WaveScriptDecision
    {
        $new = WaveClientAnswer::query()->where('subject_kind', 'script')->where('script_version_id', $versionId)->orderByDesc('id')->first();
        if ($new !== null) {
            return $new->status === 'withdrawn' ? null : self::mapScripts([$new])[$new->id];
        }

        return WaveScriptDecision::query()->where('version_id', $versionId)->orderByDesc('id')->first();
    }

    /** @return Collection<int, WaveScriptDecision> oldest first */
    public static function scriptDecisionsOfVersion(int $versionId): Collection
    {
        return self::mergeScripts(
            array_values(WaveScriptDecision::query()->where('version_id', $versionId)->orderBy('id')->get()->all()),
            array_values(WaveClientAnswer::query()->where('subject_kind', 'script')->where('script_version_id', $versionId)->orderBy('id')->get()->all()),
        );
    }

    /** @return Collection<int, WaveScriptDecision> oldest first */
    public static function scriptDecisionsOfScript(int $scriptId): Collection
    {
        return self::mergeScripts(
            array_values(WaveScriptDecision::query()->where('script_id', $scriptId)->orderBy('id')->get()->all()),
            array_values(WaveClientAnswer::query()->where('subject_kind', 'script')->where('script_id', $scriptId)->orderBy('id')->get()->all()),
        );
    }

    /**
     * The version id of the newest approved decision of each script given.
     *
     * @param  list<int>  $scriptIds
     * @return array<int, int> script id => version id
     */
    public static function scriptApprovedVersionIds(array $scriptIds): array
    {
        if ($scriptIds === []) {
            return [];
        }
        $out = [];
        foreach (WaveScriptDecision::query()->whereIn('script_id', $scriptIds)->where('status', 'approved')->orderBy('id')->get(['script_id', 'version_id']) as $d) {
            $out[(int) $d->script_id] = (int) $d->version_id;
        }
        foreach (WaveClientAnswer::query()->where('subject_kind', 'script')->whereIn('script_id', $scriptIds)->where('status', 'approved')->orderBy('id')->get(['script_id', 'script_version_id']) as $a) {
            $out[(int) $a->script_id] = (int) $a->script_version_id;
        }

        return $out;
    }

    public static function scriptPurge(int $scriptId): int
    {
        return WaveScriptDecision::query()->where('script_id', $scriptId)->delete()
            + WaveClientAnswer::query()->where('subject_kind', 'script')->where('script_id', $scriptId)->delete();
    }

    /**
     * PL-5.1 2.1: who an answer is from, for the agency screens. `by` is client (the client person's name is in `client_name`), or agency
     * (recorded on the client's behalf: `behalf_reason` is why, `client_name` is who at the client said it, if anyone). `answer_status`
     * keeps `withdrawn` (an undone answer) which the legacy `status` hides.
     *
     * @return array{by: string, behalf_reason: ?string, answer_status: string, copy: ?int}
     */
    public static function whoOf(Model $d): array
    {
        $by = (string) $d->getAttribute('by_kind');
        $copy = $d->getAttribute('copy');

        return [
            'by' => $by === WaveClientAnswer::BY_CLIENT ? 'client' : 'agency',
            'behalf_reason' => $d->getAttribute('behalf_reason'),
            'answer_status' => (string) ($d->getAttribute('answer_status') ?? ''),
            'copy' => $copy === null ? null : (int) $copy,
        ];
    }

    /**
     * Every section answer of a wave (USPs, personas, matrix), newest first, shaped for the agency screens (PL-5.1 2.1).
     *
     * @return list<array<string, mixed>>
     */
    public static function sectionRows(int $waveId): array
    {
        $rows = WaveClientAnswer::query()->where('subject_kind', 'section')->where('wave_id', $waveId)->orderByDesc('id')->get();
        $shaped = self::shape(array_values($rows->all()));
        $markets = WaveMarket::query()->whereIn('id', $rows->pluck('market_id')->filter()->unique()->all())->pluck('ulid', 'id');
        $out = [];
        foreach ($rows as $r) {
            $s = $shaped[$r->id];
            $out[] = [
                'id' => $r->ulid, 'section' => (string) $r->section_key, 'market' => $r->market_id === null ? null : ($markets[$r->market_id] ?? null),
                'status' => (string) $r->status, 'content_hash' => $r->content_hash, 'by' => $r->by_kind === WaveClientAnswer::BY_CLIENT ? 'client' : 'agency',
                'client_name' => $s['attrs']['client_name'], 'behalf_reason' => $r->behalf_reason,
                'reason' => $r->status === 'approved' ? $s['attrs']['note'] : $s['attrs']['comment'],
                'recorded_by' => $s['user']?->name, 'recorded_at' => $r->answered_at->toIso8601String(),
            ];
        }

        return $out;
    }

    // ---- mapping: an answers row shaped like a legacy decision row ----

    /**
     * @param  list<WaveClientAnswer>  $rows
     * @return array<int, WaveClientAnswer>
     */
    private static function byId(array $rows): array
    {
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r->id] = $r;
        }

        return $out;
    }

    /**
     * @param  list<WaveClientAnswer>  $rows
     * @return array{names: array<int, string>, users: array<int, User>, reasons: array<int, string|null>, numbers: array{concept: array<int, int>, script: array<int, int>}}
     */
    private static function lookups(array $rows): array
    {
        $personIds = array_values(array_unique(array_filter(array_map(static fn (WaveClientAnswer $r): ?int => $r->client_person_id === null ? null : (int) $r->client_person_id, $rows))));
        $userIds = array_values(array_unique(array_filter(array_map(static fn (WaveClientAnswer $r): ?int => $r->recorded_by_user_id === null ? null : (int) $r->recorded_by_user_id, $rows))));
        $reasonIds = array_values(array_unique(array_filter(array_map(static fn (WaveClientAnswer $r): ?int => $r->reason_comment_id === null ? null : (int) $r->reason_comment_id, $rows))));
        $conceptVersions = array_values(array_unique(array_filter(array_map(static fn (WaveClientAnswer $r): ?int => $r->concept_version_id === null ? null : (int) $r->concept_version_id, $rows))));
        $scriptVersions = array_values(array_unique(array_filter(array_map(static fn (WaveClientAnswer $r): ?int => $r->script_version_id === null ? null : (int) $r->script_version_id, $rows))));

        return [
            'names' => $personIds === [] ? [] : DB::table('client_people')->whereIn('id', $personIds)->pluck('name', 'id')->map(static fn ($n): string => (string) $n)->all(),
            'users' => $userIds === [] ? [] : User::query()->whereIn('id', $userIds)->get(['id', 'ulid', 'name'])->keyBy('id')->all(),
            'reasons' => $reasonIds === [] ? [] : DB::table('wave_client_comments')->whereIn('id', $reasonIds)->pluck('body', 'id')->all(),
            'numbers' => [
                'concept' => $conceptVersions === [] ? [] : DB::table('wave_concept_versions')->whereIn('id', $conceptVersions)->pluck('number', 'id')->map(static fn ($n): int => (int) $n)->all(),
                'script' => $scriptVersions === [] ? [] : DB::table('wave_script_versions')->whereIn('id', $scriptVersions)->pluck('number', 'id')->map(static fn ($n): int => (int) $n)->all(),
            ],
        ];
    }

    /**
     * @param  list<WaveClientAnswer>  $rows
     * @return array<int, array<string, mixed>> answer id => the common attributes of the legacy shape
     */
    private static function shape(array $rows): array
    {
        $l = self::lookups($rows);
        $out = [];
        foreach ($rows as $r) {
            $client = $r->by_kind === WaveClientAnswer::BY_CLIENT;
            $name = $client
                ? ($r->client_person_id === null ? 'A former client contact' : ($l['names'][(int) $r->client_person_id] ?? 'A former client contact'))
                : (string) ($r->behalf_client_name ?? '');
            $reason = $r->reason_comment_id === null ? null : ($l['reasons'][(int) $r->reason_comment_id] ?? null);
            $out[$r->id] = [
                'attrs' => [
                    'ulid' => $r->ulid, 'agency_id' => $r->agency_id, 'wave_id' => $r->wave_id, 'market_id' => $r->market_id,
                    'client_name' => $name, 'note' => $r->status === 'approved' ? $reason : null, 'comment' => $r->status === 'approved' ? null : $reason,
                    'recorded_by_user_id' => $r->recorded_by_user_id, 'recorded_at' => $r->answered_at,
                ],
                'user' => $r->recorded_by_user_id === null ? null : ($l['users'][(int) $r->recorded_by_user_id] ?? null),
                'extra' => [
                    'by_kind' => (string) $r->by_kind, 'behalf_reason' => $r->behalf_reason, 'answer_status' => (string) $r->status,
                    'copy' => $r->concept_version_id !== null ? ($l['numbers']['concept'][(int) $r->concept_version_id] ?? null) : ($r->script_version_id !== null ? ($l['numbers']['script'][(int) $r->script_version_id] ?? null) : null),
                ],
            ];
        }

        return $out;
    }

    /**
     * @param  list<WaveClientAnswer>  $rows
     * @return array<int, WaveConceptDecision>
     */
    private static function mapConcepts(array $rows): array
    {
        $out = [];
        $byId = self::byId($rows);
        foreach (self::shape($rows) as $id => $s) {
            $row = $byId[$id];
            $d = new WaveConceptDecision;
            $d->forceFill($s['attrs'] + [
                'concept_id' => $row->concept_id, 'status' => $row->status === 'withdrawn' ? ConceptStatus::Awaiting : ConceptStatus::from($row->status),
                'source' => $row->by_kind === WaveClientAnswer::BY_CLIENT ? 'client' : 'agency',
            ]);
            foreach ($s['extra'] as $k => $v) {
                $d->setAttribute($k, $v);
            }
            $d->setRelation('recordedBy', $s['user']);
            $out[$id] = $d;
        }

        return $out;
    }

    /**
     * @param  list<WaveClientAnswer>  $rows
     * @return array<int, WaveCreatorDecision>
     */
    private static function mapCreators(array $rows): array
    {
        $out = [];
        $byId = self::byId($rows);
        foreach (self::shape($rows) as $id => $s) {
            $row = $byId[$id];
            $d = new WaveCreatorDecision;
            $d->forceFill($s['attrs'] + ['wave_creator_id' => $row->wave_creator_id, 'status' => CreatorDecisionStatus::from($row->status)]);
            foreach ($s['extra'] as $k => $v) {
                $d->setAttribute($k, $v);
            }
            $d->setRelation('recordedBy', $s['user']);
            $out[$id] = $d;
        }

        return $out;
    }

    /**
     * @param  list<WaveClientAnswer>  $rows
     * @return array<int, WaveScriptDecision>
     */
    private static function mapScripts(array $rows): array
    {
        $out = [];
        $byId = self::byId($rows);
        foreach (self::shape($rows) as $id => $s) {
            $row = $byId[$id];
            $d = new WaveScriptDecision;
            $d->forceFill($s['attrs'] + [
                'script_id' => $row->script_id, 'version_id' => $row->script_version_id, 'status' => $row->status,
                'source' => $row->by_kind === WaveClientAnswer::BY_CLIENT ? 'client' : 'agency',
            ]);
            foreach ($s['extra'] as $k => $v) {
                $d->setAttribute($k, $v);
            }
            $d->setRelation('recordedBy', $s['user']);
            $out[$id] = $d;
        }

        return $out;
    }

    private static function legacyConcept(WaveConceptDecision $d): WaveConceptDecision
    {
        $d->setAttribute('by_kind', 'legacy');
        $d->setAttribute('behalf_reason', null);
        $d->setAttribute('answer_status', $d->status->value);
        $d->setAttribute('copy', null);

        return $d;
    }

    /**
     * @param  list<WaveCreatorDecision>  $legacy
     * @param  list<WaveClientAnswer>  $new
     * @return Collection<int, WaveCreatorDecision> newest first
     */
    private static function mergeCreators(array $legacy, array $new): Collection
    {
        foreach ($legacy as $d) {
            $d->setAttribute('by_kind', 'legacy');
            $d->setAttribute('behalf_reason', null);
            $d->setAttribute('answer_status', $d->status->value);
        }
        $all = [...$legacy, ...array_values(self::mapCreators($new))];

        return new Collection(self::newestFirst($all));
    }

    /**
     * @param  list<WaveScriptDecision>  $legacy
     * @param  list<WaveClientAnswer>  $new
     * @return Collection<int, WaveScriptDecision> oldest first
     */
    private static function mergeScripts(array $legacy, array $new): Collection
    {
        foreach ($legacy as $d) {
            $d->setAttribute('by_kind', 'legacy');
            $d->setAttribute('behalf_reason', null);
            $d->setAttribute('answer_status', (string) $d->status);
        }
        $all = [...$legacy, ...array_values(self::mapScripts($new))];

        return new Collection(self::oldestFirst($all));
    }

    /**
     * A STABLE sort by time (the input is already in write order, so rows of the same second keep it).
     *
     * @template T of WaveConceptDecision|WaveCreatorDecision|WaveScriptDecision
     *
     * @param  list<T>  $rows
     * @return list<T>
     */
    private static function oldestFirst(array $rows): array
    {
        $keyed = [];
        foreach ($rows as $i => $row) {
            $keyed[] = [$row->recorded_at->getTimestamp(), $i, $row];
        }
        usort($keyed, static fn (array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

        return array_map(static fn (array $k) => $k[2], $keyed);
    }

    /**
     * @template T of WaveConceptDecision|WaveCreatorDecision|WaveScriptDecision
     *
     * @param  list<T>  $rows
     * @return list<T>
     */
    private static function newestFirst(array $rows): array
    {
        return array_reverse(self::oldestFirst($rows));
    }
}
