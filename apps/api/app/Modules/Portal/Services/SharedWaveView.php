<?php

declare(strict_types=1);

namespace App\Modules\Portal\Services;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Creators\Enums\VerificationLevel;
use App\Modules\Creators\Models\Creator;
use App\Modules\Creators\Models\CreatorPortfolioItem;
use App\Modules\Portal\Enums\ShareSection;
use App\Modules\Portal\Models\WaveClientConcept;
use App\Modules\Portal\Models\WaveClientCreator;
use App\Modules\Portal\Models\WaveClientShare;
use App\Modules\Strategy\Enums\CreatorDecisionStatus;
use App\Modules\Strategy\Models\WaveClientComment;
use App\Modules\Strategy\Models\WaveConcept;
use App\Modules\Strategy\Models\WaveConceptDecision;
use App\Modules\Strategy\Models\WaveConceptImage;
use App\Modules\Strategy\Models\WaveCreator;
use App\Modules\Strategy\Models\WaveCreatorDecision;
use App\Modules\Strategy\Models\WaveMatrixCell;
use App\Modules\Strategy\Models\WavePersona;
use App\Modules\Strategy\Models\WavePersonaAngle;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Strategy\Models\WaveScriptDecision;
use App\Modules\Strategy\Models\WaveScriptVersion;
use App\Modules\Strategy\Models\WaveScriptVersionImage;
use App\Modules\Strategy\Models\WaveUsp;
use App\Modules\Strategy\Services\ClientAnswers;
use App\Modules\Strategy\Services\ConceptLinkRules;
use App\Modules\Strategy\Services\ConceptVersions;
use App\Modules\Strategy\Services\ScriptConcept;
use App\Modules\Waves\Models\Wave;
use App\Modules\Waves\Models\WaveMarket;
use Illuminate\Support\Collection;

/**
 * What a brand's people see (PL-4.2, S4): ONE builder for the portal routes and for "Preview as client" (ruling 14), so the two
 * cannot drift. Every payload is an ALLOW-LIST: each key is named here, from model attributes. Nothing here calls an agency
 * presenter or maps a model with `toArray()` (ruling 15; an architecture test pins it), because those mix in internal fields
 * (notes, drafts, hypotheses, decision names and comments, agency users, creator contact data).
 *
 * Every method answers `null` for "not there" and "not shared" alike, and the controllers turn both into the SAME 404: a client
 * cannot tell an unshared item from one that does not exist. Nothing is visible until the agency switched it on; a creator and a
 * concept only when also ticked; a script only as its latest SENT frozen version, for the creator now in its slot.
 *
 * The wave is always found by agency AND brand ({@see self::findWave()}): the explicit second layer beside `SetPortalTenancy`.
 */
final class SharedWaveView
{
    /** Up to three example links of a creator (the frame draws three). */
    private const EXAMPLE_LINKS = 3;

    /** The signed-in person the facts (own answer, `mine`) are read for; null in the agency's preview. */
    private ?int $personId = null;

    /** A copy of this builder that reads the facts of one person (PL-5.1 S11). */
    public function forPerson(?int $personId): self
    {
        $copy = clone $this;
        $copy->personId = $personId;

        return $copy;
    }

    public function findWave(string $ulid, int $agencyId, int $brandId): ?Wave
    {
        return Wave::query()->where('ulid', $ulid)->where('agency_id', $agencyId)->where('brand_id', $brandId)->first();
    }

    /**
     * E1: the brand's waves that have at least one shared section.
     *
     * @return array<string, mixed>
     */
    public function waves(int $agencyId, int $brandId): array
    {
        $waves = Wave::query()->where('agency_id', $agencyId)->where('brand_id', $brandId)
            ->whereIn('id', WaveClientShare::query()->where('agency_id', $agencyId)->where('brand_id', $brandId)->select('wave_id'))
            ->orderByDesc('id')->get();
        $shares = WaveClientShare::query()->where('agency_id', $agencyId)->where('brand_id', $brandId)->whereIn('wave_id', $waves->pluck('id'))->get()->groupBy('wave_id');
        $markets = WaveMarket::query()->whereIn('wave_id', $waves->pluck('id'))->orderBy('position')->orderBy('id')->get()->groupBy('wave_id');

        $data = [];
        foreach ($waves as $wave) {
            $rows = $shares->get($wave->id, collect());
            $marketIds = $rows->pluck('market_id')->filter()->unique()->all();
            $data[] = [
                'id' => $wave->ulid,
                'name' => $wave->name,
                'shared_at' => $rows->max('shared_at')?->toIso8601String(),
                'markets' => $markets->get($wave->id, collect())->filter(static fn (WaveMarket $m): bool => in_array($m->id, $marketIds, true))
                    ->map(static fn (WaveMarket $m): array => ['id' => $m->ulid, 'code' => $m->code, 'name' => $m->name])->values()->all(),
            ];
        }

        return ['data' => $data];
    }

    /**
     * PL-6X.2 (Home): how many shared items of this wave still wait for the client's answer. Only what the client can SEE counts: a concept the
     * agency shared and ticked that is still `awaiting`; a visible creator and a visible script (latest sent version) with no current decision (an
     * undo reads as no decision). "Changes requested" and "approved" are decided, so they are NOT counted, and a section the agency did not share
     * counts for nothing. The same visibility helpers as the headers, so the two cannot disagree.
     */
    public function awaiting(Wave $wave): int
    {
        $shares = $this->shares($wave);
        if ($shares->isEmpty()) {
            return 0;
        }
        $marketIds = $shares->pluck('market_id')->filter()->unique()->all();
        $n = 0;
        foreach (WaveMarket::query()->where('wave_id', $wave->id)->whereIn('id', $marketIds)->get() as $market) {
            if ($this->isShared($shares, ShareSection::Concepts, $market->id)) {
                $ids = WaveClientConcept::query()->where('wave_id', $wave->id)->where('market_id', $market->id)->pluck('concept_id');
                $n += WaveConcept::query()->whereIn('id', $ids)->get()->filter(static fn (WaveConcept $c): bool => $c->status->value === 'awaiting')->count();
            }
            if ($this->isShared($shares, ShareSection::Creators, $market->id)) {
                foreach ($this->visibleCreators($wave, $market) as [, $slot]) {
                    $n += $this->latestCreatorDecision($slot) === null ? 1 : 0;
                }
            }
            if ($this->isShared($shares, ShareSection::Scripts, $market->id)) {
                foreach ($this->visibleCreators($wave, $market) as [, $slot]) {
                    foreach ($this->visibleScripts($slot) as [, $version]) {
                        $n += $this->latestScriptDecision($version) === null ? 1 : 0;
                    }
                }
            }
        }

        return $n;
    }

    /**
     * E2: the wave header: the markets that have something shared and the section states of each.
     *
     * @return array<string, mixed>|null
     */
    public function header(Wave $wave): ?array
    {
        $shares = $this->shares($wave);
        if ($shares->isEmpty()) {
            return null;
        }
        $marketIds = $shares->pluck('market_id')->filter()->unique()->all();
        $markets = WaveMarket::query()->where('wave_id', $wave->id)->whereIn('id', $marketIds)->orderBy('position')->orderBy('id')->get();

        $out = [];
        foreach ($markets as $market) {
            $sections = [];
            foreach (ShareSection::cases() as $section) {
                if (! $section->perMarket()) {
                    continue;
                }
                $shared = $this->isShared($shares, $section, $market->id);
                $sections[] = ['section' => $section->value] + ($shared ? $this->counts($wave, $market, $section) : ['shared' => false, 'count' => null, 'approved' => null, 'decision' => null]);
            }
            $out[] = ['id' => $market->ulid, 'code' => $market->code, 'name' => $market->name, 'sections' => $sections];
        }
        $usps = $this->isShared($shares, ShareSection::Usps, null);

        return ['data' => [
            'id' => $wave->ulid,
            'name' => $wave->name,
            'usps' => $usps ? ['shared' => true, 'count' => WaveUsp::query()->where('wave_id', $wave->id)->count(), 'approved' => null, 'decision' => $this->sectionDecision($wave, ShareSection::Usps, null)] : ['shared' => false, 'count' => null, 'approved' => null, 'decision' => null],
            'markets' => $out,
        ]];
    }

    /**
     * E3.
     *
     * @return array<string, mixed>|null
     */
    public function usps(Wave $wave): ?array
    {
        if (! $this->isShared($this->shares($wave), ShareSection::Usps, null)) {
            return null;
        }

        return $this->withSectionMeta(['data' => [
            'audience_title' => $wave->usp_audience_title,
            'usps' => WaveUsp::query()->where('wave_id', $wave->id)->orderBy('position')->orderBy('id')->get()
                ->map(static fn (WaveUsp $u): array => ['id' => $u->ulid, 'color_key' => $u->color_key->value, 'position' => $u->position, 'title' => $u->title, 'explainer' => $u->explainer])
                ->values()->all(),
        ]], $wave, 'usps', null);
    }

    /**
     * E4.
     *
     * @return array<string, mixed>|null
     */
    public function personas(Wave $wave, string $marketUlid): ?array
    {
        $market = $this->sharedMarket($wave, $marketUlid, ShareSection::Personas);
        if ($market === null) {
            return null;
        }
        $personas = WavePersona::query()->where('wave_id', $wave->id)->where('market_id', $market->id)->orderBy('slot')->orderBy('id')->with(['angles.usp'])->get();

        return $this->withSectionMeta(['data' => $personas->map(static fn (WavePersona $p): array => [
            'id' => $p->ulid,
            'slot' => $p->slot,
            'color_key' => $p->colorKey()->value,
            'code' => $p->code,
            'title' => $p->title,
            'name' => $p->name,
            'pronoun' => $p->pronoun->value,
            'summary' => $p->summary,
            'core_job' => $p->core_job,
            'need' => $p->need,
            'drivers' => array_values($p->drivers ?? []),
            'goals' => array_values($p->goals ?? []),
            'self_talk' => array_values($p->self_talk ?? []),
            'barriers' => array_values($p->barriers ?? []),
            'angles' => $p->angles->map(static fn (WavePersonaAngle $a): array => ['usp_title' => $a->usp->title, 'color_key' => $a->usp->color_key->value, 'explanation' => $a->explanation])->values()->all(),
        ])->values()->all()], $wave, 'personas', $market->id);
    }

    /**
     * E5. No rationale, no source, no manual-angle fields.
     *
     * @return array<string, mixed>|null
     */
    public function matrix(Wave $wave, string $marketUlid): ?array
    {
        $market = $this->sharedMarket($wave, $marketUlid, ShareSection::Matrix);
        if ($market === null) {
            return null;
        }
        $usps = WaveUsp::query()->where('wave_id', $wave->id)->orderBy('position')->orderBy('id')->get();
        $personas = WavePersona::query()->where('wave_id', $wave->id)->where('market_id', $market->id)->orderBy('slot')->orderBy('id')->get();
        $cells = WaveMatrixCell::query()->where('wave_id', $wave->id)->where('market_id', $market->id)->get();
        $personaUlid = $personas->pluck('ulid', 'id');
        $uspUlid = $usps->pluck('ulid', 'id');

        return $this->withSectionMeta(['data' => [
            'usps' => $usps->map(static fn (WaveUsp $u): array => ['id' => $u->ulid, 'title' => $u->title, 'color_key' => $u->color_key->value, 'position' => $u->position])->values()->all(),
            'personas' => $personas->map(static fn (WavePersona $p): array => ['id' => $p->ulid, 'slot' => $p->slot, 'color_key' => $p->colorKey()->value, 'code' => $p->code, 'title' => $p->title, 'name' => $p->name, 'summary' => $p->summary])->values()->all(),
            'cells' => $cells->filter(static fn (WaveMatrixCell $c): bool => $personaUlid->has($c->persona_id) && $uspUlid->has($c->usp_id))
                ->map(static fn (WaveMatrixCell $c): array => ['persona' => $personaUlid[$c->persona_id], 'usp' => $uspUlid[$c->usp_id], 'level' => $c->level->value, 'message_line' => $c->message_line])
                ->values()->all(),
        ]], $wave, 'matrix', $market->id);
    }

    /**
     * E6: only the concepts the agency put forward, with the fields of the designed concept card (frame 13:5062) and no others.
     *
     * @return array<string, mixed>|null
     */
    public function concepts(Wave $wave, string $marketUlid): ?array
    {
        $market = $this->sharedMarket($wave, $marketUlid, ShareSection::Concepts);
        if ($market === null) {
            return null;
        }
        $ticked = WaveClientConcept::query()->where('wave_id', $wave->id)->where('market_id', $market->id)->pluck('concept_id');
        $concepts = WaveConcept::query()->where('wave_id', $wave->id)->where('market_id', $market->id)->whereIn('id', $ticked)
            ->orderBy('position')->orderBy('id')->with(['persona', 'chips.usp', 'images', 'links'])->get();
        $newest = ClientAnswers::conceptLatest(array_values(array_map('intval', $concepts->modelKeys())));
        $copies = ConceptVersions::latestTwoOf(array_values(array_map('intval', $concepts->modelKeys())));
        $agency = Agency::query()->withoutGlobalScopes()->whereKey($wave->agency_id)->value('name');

        $rows = $concepts->map(function (WaveConcept $c) use ($newest, $copies, $wave, $agency): array {
            $latest = $newest[$c->id] ?? null;
            $copy = $copies[$c->id]['copy'] ?? null;
            $before = $copies[$c->id]['before'] ?? null;
            // Staging walk C2: sent again after a change, and not answered yet: what differs from the copy before. The agency's name, never a person's.
            $changed = $copy !== null && $before !== null && $c->status->value === 'awaiting' ? ConceptVersions::changedFields($before, $copy) : [];
            // PL-5.1 ruling 6: what the client reads is the newest FROZEN copy (what was put forward), never the live concept; a concept with
            // no copy yet (rows from before copies) reads live.
            $f = $copy === null ? null : (array) $copy->content;

            return array_merge([
                'id' => $c->ulid,
                'number' => $c->position,
                'title' => $f === null ? $c->title : (string) $f['title'],
                'status' => $c->status->value,
                'decided_at' => $latest instanceof WaveConceptDecision && $c->status->value !== 'awaiting' ? $latest->recorded_at->toIso8601String() : null,
                'persona' => $f === null ? ['code' => $c->persona->code, 'title' => $c->persona->title, 'color_key' => $c->persona->colorKey()->value] : (array) $f['persona'],
                'funnel_stage' => $f === null ? $c->funnel_stage?->value : $f['funnel_stage'],
                'funnel_note' => $f === null ? $c->funnel_note : $f['funnel_note'],
                'angle' => $f === null ? $c->angle : $f['angle'],
                'primary_message' => $f === null ? $c->primary_message : $f['primary_message'],
                'hook' => $f === null ? $c->hook : $f['hook'],
                'format_visual' => $f === null ? $c->format_visual : $f['format_visual'],
                'key_points' => array_values($f === null ? ($c->key_points ?? []) : (array) $f['key_points']),
                'cta' => $f === null ? $c->cta : $f['cta'],
                'usps' => $f === null ? $c->chips->map(static fn ($chip): array => ['title' => $chip->usp->title, 'color_key' => $chip->usp->color_key->value])->values()->all() : array_values((array) $f['usps']),
                'copy' => $copy === null ? null : (int) $copy->number,
                'updated' => $copy === null || $changed === [] ? null : ['at' => $copy->made_at->toIso8601String(), 'by' => $agency, 'fields' => $changed],
                'changed_since_approval' => $c->status->value === 'approved' && ConceptVersions::changedSince($c, $copy),
                'images' => $f === null
                    ? $c->images->filter(static fn (WaveConceptImage $i): bool => $i->status === WaveConceptImage::READY)->map(static fn (WaveConceptImage $i): array => ['id' => $i->ulid, 'has_thumbnail' => $i->thumb_key !== null])->values()->all()
                    : array_values(array_map(static fn (array $i): array => ['id' => $i['ref'], 'has_thumbnail' => (bool) $i['has_thumbnail']], (array) $f['images'])),
                'links' => $f === null
                    ? $c->links->filter(static fn ($l): bool => ConceptLinkRules::isSafeHref($l->url))->map(static fn ($l): array => ['url' => $l->url, 'title' => $l->title, 'domain' => ConceptLinkRules::domain($l->url)])->values()->all()
                    : array_values(array_map(static fn (array $l): array => ['url' => $l['url'], 'title' => $l['title'], 'domain' => ConceptLinkRules::domain($l['url'])], (array) $f['links'])),
            ], $this->facts($wave, ['kind' => 'concept', 'id' => $c->id]));
        });

        return [
            'data' => $rows->values()->all(),
            'meta' => ['total' => $rows->count(), 'approved' => $rows->where('status', 'approved')->count()],
        ];
    }

    /**
     * E7: only the creators put forward (and not erased), each with the scripts that are visible when Scripts is shared.
     *
     * @return array<string, mixed>|null
     */
    public function creators(Wave $wave, string $marketUlid): ?array
    {
        $market = $this->sharedMarket($wave, $marketUlid, ShareSection::Creators);
        if ($market === null) {
            return null;
        }
        $scriptsShared = $this->isShared($this->shares($wave), ShareSection::Scripts, $market->id);
        $rows = [];
        foreach ($this->visibleCreators($wave, $market) as [$tick, $slot, $creator]) {
            $rows[] = $this->creatorRow($wave, $tick, $slot, $creator, $scriptsShared);
        }

        return ['data' => $rows];
    }

    /**
     * E8: one script, as its latest SENT frozen version for the creator now in its slot.
     *
     * @return array<string, mixed>|null
     */
    public function script(Wave $wave, string $marketUlid, string $creatorKey, string $scriptUlid): ?array
    {
        $market = $this->sharedMarket($wave, $marketUlid, ShareSection::Scripts);
        if ($market === null || ! $this->isShared($this->shares($wave), ShareSection::Creators, $market->id)) {
            return null;
        }
        $tick = WaveClientCreator::query()->where('wave_id', $wave->id)->where('market_id', $market->id)->where('ulid', $creatorKey)->first();
        $slot = $tick === null ? null : WaveCreator::query()->where('wave_id', $wave->id)->whereKey($tick->wave_creator_id)->first();
        $creator = $slot === null ? null : Creator::query()->find($slot->creator_id);
        if ($tick === null || $slot === null || $creator === null || $creator->isErased() || $tick->creator_id !== $slot->creator_id) {
            return null;
        }
        $script = WaveScript::query()->where('wave_id', $wave->id)->where('market_id', $market->id)->where('wave_creator_id', $slot->id)->whereNull('archived_at')->where('ulid', $scriptUlid)->first();
        $version = $script === null ? null : $this->latestSent($script, $slot);
        if ($script === null || $version === null) {
            return null;
        }

        return ['data' => $this->scriptBody($wave, $script, $version, $creator)];
    }

    /**
     * The image a client may fetch: resolved through the same chain as the payloads. Returns the stored row, or null.
     *
     * @return array{key: string, thumb: string|null, mime: string}|null
     */
    public function conceptImage(Wave $wave, string $marketUlid, string $conceptUlid, string $imageUlid): ?array
    {
        $market = $this->sharedMarket($wave, $marketUlid, ShareSection::Concepts);
        if ($market === null) {
            return null;
        }
        $concept = WaveConcept::query()->where('wave_id', $wave->id)->where('market_id', $market->id)->where('ulid', $conceptUlid)
            ->whereIn('id', WaveClientConcept::query()->where('wave_id', $wave->id)->select('concept_id'))->first();
        $image = $concept === null ? null : WaveConceptImage::query()->where('concept_id', $concept->id)->where('ulid', $imageUlid)->where('status', WaveConceptImage::READY)->first();

        return $image === null ? null : ['key' => $image->storage_key, 'thumb' => $image->thumb_key, 'mime' => (string) $image->mime_type];
    }

    /**
     * @return array{key: string, thumb: string|null, mime: string}|null
     */
    public function scriptImage(Wave $wave, string $marketUlid, string $creatorKey, string $scriptUlid, string $imageUlid): ?array
    {
        $body = $this->script($wave, $marketUlid, $creatorKey, $scriptUlid);
        if ($body === null) {
            return null;
        }
        // The image must belong to the version the client is looking at (the latest sent for this creator), not to any version.
        $script = WaveScript::query()->where('wave_id', $wave->id)->where('ulid', $scriptUlid)->firstOrFail();
        $version = WaveScriptVersion::query()->where('script_id', $script->id)->where('number', $body['data']['version'])->first();
        $image = $version === null ? null : WaveScriptVersionImage::query()->where('version_id', $version->id)->where('ulid', $imageUlid)->first();

        return $image === null ? null : ['key' => $image->storage_key, 'thumb' => $image->thumb_key, 'mime' => (string) $image->mime_type];
    }

    /** The creator's photo: only a creator put forward, shown, and not erased. Returns the storage path or null. */
    public function creatorPhoto(Wave $wave, string $marketUlid, string $creatorKey): ?string
    {
        $market = $this->sharedMarket($wave, $marketUlid, ShareSection::Creators);
        if ($market === null) {
            return null;
        }
        foreach ($this->visibleCreators($wave, $market) as [$tick, , $creator]) {
            if ($tick->ulid === $creatorKey) {
                return $creator->avatar_path;
            }
        }

        return null;
    }

    // ───────────────────────────── write targets (PL-5.1 S6) ─────────────────────────────
    // The writes resolve their target through the SAME rules as the reads: a miss, an unshared item, an unticked one, a foreign one and a
    // no-longer-shared one are all `null`, and the controller answers the one fixed 404.

    /** A concept the agency put forward, in a market whose Concepts section is shared. */
    public function conceptTarget(Wave $wave, string $marketUlid, string $conceptUlid): ?WaveConcept
    {
        $market = $this->sharedMarket($wave, $marketUlid, ShareSection::Concepts);
        if ($market === null) {
            return null;
        }
        $ticked = WaveClientConcept::query()->where('wave_id', $wave->id)->where('market_id', $market->id)->pluck('concept_id');

        return WaveConcept::query()->where('wave_id', $wave->id)->where('market_id', $market->id)->whereIn('id', $ticked)->where('ulid', $conceptUlid)->first();
    }

    /** A creator put forward (not erased), in a market whose Creators section is shared: the slot. The key is the tick's key, as in the reads. */
    public function creatorTarget(Wave $wave, string $marketUlid, string $creatorKey): ?WaveCreator
    {
        $market = $this->sharedMarket($wave, $marketUlid, ShareSection::Creators);
        if ($market === null) {
            return null;
        }
        foreach ($this->visibleCreators($wave, $market) as [$tick, $slot]) {
            if ($tick->ulid === $creatorKey) {
                return $slot;
            }
        }

        return null;
    }

    /**
     * A script with a version sent for the creator now in its slot, with both Creators and Scripts shared.
     *
     * @return array{0: WaveScript, 1: WaveScriptVersion}|null
     */
    public function scriptTarget(Wave $wave, string $marketUlid, string $creatorKey, string $scriptUlid): ?array
    {
        $market = $this->sharedMarket($wave, $marketUlid, ShareSection::Scripts);
        if ($market === null || ! $this->isShared($this->shares($wave), ShareSection::Creators, $market->id)) {
            return null;
        }
        $slot = $this->creatorTarget($wave, $marketUlid, $creatorKey);
        $script = $slot === null ? null : WaveScript::query()->where('wave_id', $wave->id)->where('market_id', $market->id)->where('wave_creator_id', $slot->id)->whereNull('archived_at')->where('ulid', $scriptUlid)->first();
        $version = $script === null ? null : $this->latestSent($script, $slot);

        return $script === null || $version === null ? null : [$script, $version];
    }

    /**
     * The fingerprint of a shared section as the person sees it now (what a section answer is "about"), or null when it is not shared.
     * `usps` takes no market; `personas` and `matrix` need one.
     */
    public function sectionHash(Wave $wave, string $section, ?string $marketUlid): ?string
    {
        $payload = match ($section) {
            'usps' => $marketUlid === null ? $this->usps($wave) : null,
            'personas' => $marketUlid === null ? null : $this->personas($wave, $marketUlid),
            'matrix' => $marketUlid === null ? null : $this->matrix($wave, $marketUlid),
            default => null,
        };

        return $payload === null ? null : hash('sha256', (string) json_encode(self::sorted($payload['data'] ?? $payload)));
    }

    /**
     * PL-5.1 S8: is the thing a comment hangs on still shared with this person's brand (its section ticked, its concept ticked, its creator
     * put forward, its script sent)? A comment on something that is no longer shared is a miss, like every other unshared target.
     */
    public function commentShared(Wave $wave, WaveClientComment $c): bool
    {
        $market = $c->market_id === null ? null : WaveMarket::query()->where('wave_id', $wave->id)->find($c->market_id);
        if ($c->anchor_kind === 'section') {
            return $this->sectionHash($wave, (string) $c->section_key, $market?->ulid) !== null;
        }
        if ($market === null) {
            return false;
        }
        if ($c->concept_id !== null) {
            $concept = WaveConcept::query()->where('wave_id', $wave->id)->find($c->concept_id);

            return $concept !== null && $this->conceptTarget($wave, $market->ulid, $concept->ulid) !== null;
        }
        $script = $c->script_id === null ? null : WaveScript::query()->where('wave_id', $wave->id)->find($c->script_id);
        $slotId = $script !== null ? $script->wave_creator_id : $c->wave_creator_id;
        foreach ($this->visibleCreators($wave, $market) as [$tick, $slot]) {
            if ($slot->id !== $slotId) {
                continue;
            }

            return $script === null
                ? $this->creatorTarget($wave, $market->ulid, $tick->ulid) !== null
                : $this->scriptTarget($wave, $market->ulid, $tick->ulid, $script->ulid) !== null;
        }

        return false;
    }

    /** @param array{kind: string, id: int, market_id?: int|null, section?: string|null} $item @return array<string, mixed> */
    private function facts(Wave $wave, array $item): array
    {
        return PortalItemFacts::of($wave, $item, $this->personId);
    }

    /**
     * A section approval is SHOWN ONLY (ruling 5): its facts ride in `meta`, beside the content.
     *
     * @param  array<string, mixed>  $out
     * @return array<string, mixed>
     */
    private function withSectionMeta(array $out, Wave $wave, string $section, ?int $marketId): array
    {
        $out['meta'] = $this->facts($wave, ['kind' => 'section', 'id' => 0, 'section' => $section, 'market_id' => $marketId]);

        return $out;
    }

    /** @return mixed the value with every object's keys sorted (a fingerprint that does not depend on key order) */
    private static function sorted(mixed $v): mixed
    {
        if (! is_array($v)) {
            return $v;
        }
        $out = array_map(static fn ($x) => self::sorted($x), $v);
        if (! array_is_list($out)) {
            ksort($out);
        }

        return $out;
    }

    // ───────────────────────────── internals ─────────────────────────────

    /** @return Collection<int, WaveClientShare> */
    private function shares(Wave $wave): Collection
    {
        return WaveClientShare::query()->where('wave_id', $wave->id)->where('agency_id', $wave->agency_id)->where('brand_id', $wave->brand_id)->get();
    }

    /** @param Collection<int, WaveClientShare> $shares */
    private function isShared(Collection $shares, ShareSection $section, ?int $marketId): bool
    {
        return $shares->contains(static fn (WaveClientShare $s): bool => $s->section === $section->value && $s->market_id === $marketId);
    }

    private function sharedMarket(Wave $wave, string $marketUlid, ShareSection $section): ?WaveMarket
    {
        $market = WaveMarket::query()->where('wave_id', $wave->id)->where('ulid', $marketUlid)->first();
        if ($market === null || ! $this->isShared($this->shares($wave), $section, $market->id)) {
            return null;
        }

        return $market;
    }

    /**
     * Staging walk B4 (2026-12-21): the client's current decision on a whole section (USPs, Personas, Messaging matrix), for the step bar:
     * approved, changes_requested, or null (no answer, or an undone one). The newest answer is the current one, as on the section's own page.
     * SHOWN ONLY (PL-5.1 ruling 5): it opens and locks nothing. A section answered item by item (concepts, creators, scripts) has none.
     */
    private function sectionDecision(Wave $wave, ShareSection $section, ?int $marketId): ?string
    {
        $status = (string) ClientAnswers::currentSectionAnswer($wave->id, $section->value, $marketId)?->status;

        return in_array($status, ['approved', 'changes_requested'], true) ? $status : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function counts(Wave $wave, WaveMarket $market, ShareSection $section): array
    {
        $count = 0;
        $approved = null;
        $decision = null;
        switch ($section) {
            case ShareSection::Personas:
            case ShareSection::Matrix:
                $count = WavePersona::query()->where('wave_id', $wave->id)->where('market_id', $market->id)->count();
                $decision = $this->sectionDecision($wave, $section, $market->id);
                break;
            case ShareSection::Concepts:
                $ids = WaveClientConcept::query()->where('wave_id', $wave->id)->where('market_id', $market->id)->pluck('concept_id');
                $concepts = WaveConcept::query()->whereIn('id', $ids)->get();
                $count = $concepts->count();
                $approved = $concepts->filter(static fn (WaveConcept $c): bool => $c->status->value === 'approved')->count();
                break;
            case ShareSection::Creators:
                $visible = $this->visibleCreators($wave, $market);
                $count = count($visible);
                $approved = 0;
                foreach ($visible as [, $slot]) {
                    $approved += $this->latestCreatorDecision($slot)?->status->value === 'approved' ? 1 : 0;
                }
                break;
            case ShareSection::Scripts:
                $count = 0;
                $approved = 0;
                foreach ($this->visibleCreators($wave, $market) as [, $slot]) {
                    foreach ($this->visibleScripts($slot) as [, $version]) {
                        $count++;
                        $approved += $this->latestScriptDecision($version)?->status === 'approved' ? 1 : 0;
                    }
                }
                break;
            case ShareSection::Usps:
                break;
        }

        return ['shared' => true, 'count' => $count, 'approved' => $approved, 'decision' => $decision];
    }

    /**
     * The creators put forward, in slot order, not erased: [tick, slot, creator].
     *
     * @return list<array{0: WaveClientCreator, 1: WaveCreator, 2: Creator}>
     */
    private function visibleCreators(Wave $wave, WaveMarket $market): array
    {
        $ticks = WaveClientCreator::query()->where('wave_id', $wave->id)->where('market_id', $market->id)->get()->keyBy('wave_creator_id');
        if ($ticks->isEmpty()) {
            return [];
        }
        $slots = WaveCreator::query()->where('wave_id', $wave->id)->where('market_id', $market->id)->whereIn('id', $ticks->keys())->orderBy('slot')->orderBy('id')->with('persona')->get();
        $creators = Creator::query()->whereIn('id', $slots->pluck('creator_id'))->get()->keyBy('id');

        $out = [];
        foreach ($slots as $slot) {
            $tick = $ticks->get($slot->id);
            $creator = $creators->get($slot->creator_id);
            // A tick that names another creator than the slot now holds is never shown (the database also forbids it).
            if ($tick === null || $creator === null || $creator->isErased() || $tick->creator_id !== $slot->creator_id) {
                continue;
            }
            $out[] = [$tick, $slot, $creator];
        }

        return $out;
    }

    /**
     * @return array<string, mixed>
     */
    private function creatorRow(Wave $wave, WaveClientCreator $tick, WaveCreator $slot, Creator $creator, bool $scriptsShared): array
    {
        $decision = $this->latestCreatorDecision($slot);
        $scripts = [];
        if ($scriptsShared) {
            foreach ($this->visibleScripts($slot) as [$script, $version]) {
                $d = $this->latestScriptDecision($version);
                $scripts[] = [
                    'id' => $script->ulid,
                    'number' => $script->number,
                    'version' => $version->number,
                    'sent_at' => $version->sent_at->toIso8601String(),
                    'decision' => $d === null ? null : ['status' => $d->status, 'decided_at' => $d->recorded_at->toIso8601String()],
                ] + array_intersect_key($this->facts($wave, ['kind' => 'script', 'id' => $script->id]), ['answer' => 1, 'comments' => 1]);
            }
        }

        return [
            'id' => $tick->ulid,
            'slot_code' => $slot->slot_code,
            'name' => $creator->display_name,
            'verified' => in_array($creator->verification_level, [VerificationLevel::KycVerified, VerificationLevel::TierVerified], true),
            'country_code' => $creator->country_code,
            'region' => $creator->region,
            'age' => $creator->age(),
            'primary_language' => $creator->primary_language,
            'categories' => array_values($creator->categories ?? []),
            'persona' => $slot->persona === null ? null : ['code' => $slot->persona->code, 'title' => $slot->persona->title],
            'example_links' => $this->exampleLinks($creator),
            'has_photo' => $creator->avatar_path !== null,
            'decision' => $decision === null ? null : ['status' => $decision->status->value, 'decided_at' => $decision->recorded_at->toIso8601String()],
            'scripts' => $scripts,
        ] + $this->facts($wave, ['kind' => 'creator', 'id' => $slot->id]);
    }

    /** @return list<array{url: string, domain: string}> */
    private function exampleLinks(Creator $creator): array
    {
        $out = [];
        $items = CreatorPortfolioItem::query()->where('creator_id', $creator->id)->whereNotNull('external_url')->orderBy('position')->orderBy('id')->get();
        foreach ($items as $item) {
            $url = (string) $item->external_url;
            if (ConceptLinkRules::isSafeHref($url) && count($out) < self::EXAMPLE_LINKS) {
                $out[] = ['url' => $url, 'domain' => ConceptLinkRules::domain($url)];
            }
        }

        return $out;
    }

    private function latestCreatorDecision(WaveCreator $slot): ?WaveCreatorDecision
    {
        $newest = ClientAnswers::creatorNewest($slot->id);

        // An undo reads as "no answer" to the person (PL-5.1 ruling 3).
        return $newest?->status === CreatorDecisionStatus::Withdrawn ? null : $newest;
    }

    /**
     * The live scripts of a slot that have a version sent for the creator the slot holds now: [script, latest such version].
     *
     * @return list<array{0: WaveScript, 1: WaveScriptVersion}>
     */
    private function visibleScripts(WaveCreator $slot): array
    {
        $out = [];
        $scripts = WaveScript::query()->where('wave_creator_id', $slot->id)->whereNull('archived_at')->orderBy('number')->orderBy('id')->get();
        foreach ($scripts as $script) {
            $version = $this->latestSent($script, $slot);
            if ($version !== null) {
                $out[] = [$script, $version];
            }
        }

        return $out;
    }

    private function latestSent(WaveScript $script, WaveCreator $slot): ?WaveScriptVersion
    {
        return WaveScriptVersion::query()->where('script_id', $script->id)->where('creator_id', $slot->creator_id)->orderByDesc('number')->first();
    }

    private function latestScriptDecision(WaveScriptVersion $version): ?WaveScriptDecision
    {
        return ClientAnswers::scriptNewestOfVersion($version->id);
    }

    /**
     * The frozen content of a version, field by field. Never the live script.
     *
     * @return array<string, mixed>
     */
    private function scriptBody(Wave $wave, WaveScript $script, WaveScriptVersion $version, Creator $creator): array
    {
        $c = $version->content;
        $brief = (array) ($c['brief'] ?? []);
        $images = WaveScriptVersionImage::query()->where('version_id', $version->id)->orderBy('position')->orderBy('id')->get()->keyBy('ulid');
        $imageOut = static function (array $ids) use ($images): array {
            $out = [];
            foreach ($ids as $id) {
                $row = $images->get($id);
                if ($row !== null) {
                    $out[] = ['id' => $row->ulid, 'has_thumbnail' => $row->thumb_key !== null];
                }
            }

            return $out;
        };

        // Nothing empty is shown to the client (PL-4.2 fix 5): decided here, so the portal and "Preview as client" cannot differ.
        $filled = static fn (mixed $v): bool => is_string($v) && trim($v) !== '';
        $anyText = static fn (mixed $texts): bool => count(array_filter((array) $texts, $filled)) > 0;
        $declared = array_values((array) ($c['languages'] ?? ['en']));
        $withText = array_values(array_filter($declared, static function (string $lang) use ($c, $filled): bool {
            foreach ((array) ($c['hooks'] ?? []) as $h) {
                foreach (['audio', 'overlay'] as $kind) {
                    if ($filled($h['texts'][$kind][$lang] ?? null)) {
                        return true;
                    }
                }
            }
            foreach ((array) ($c['lines'] ?? []) as $l) {
                if ($filled($l['texts'][$lang] ?? null)) {
                    return true;
                }
            }

            return false;
        }));
        $languages = $withText === [] ? array_slice($declared, 0, 1) : $withText;
        // In the order of `languages` (PostgreSQL's jsonb hands object keys back sorted, not as stored).
        $only = static function (mixed $texts) use ($languages): array {
            $out = [];
            foreach ($languages as $lang) {
                if (array_key_exists($lang, (array) $texts)) {
                    $out[$lang] = ((array) $texts)[$lang];
                }
            }

            return $out;
        };

        $hooks = [];
        foreach ((array) ($c['hooks'] ?? []) as $h) {
            $audio = $only($h['texts']['audio'] ?? []);
            $overlay = $only($h['texts']['overlay'] ?? []);
            $images = $imageOut((array) ($h['images'] ?? []));
            if (! $anyText($audio) && ! $anyText($overlay) && ! $filled($h['visual_description'] ?? null) && $images === []) {
                continue;   // a hook with nothing in it; the others keep their letters
            }
            $hooks[] = [
                'ref' => $h['ref'] ?? null,
                'letter' => $h['letter'],
                'shot_type' => $h['shot_type'] ?? null,
                'visual_description' => $filled($h['visual_description'] ?? null) ? $h['visual_description'] : null,
                'audio' => (object) $audio,
                'overlay' => (object) $overlay,
                'images' => $images,
            ];
        }
        $lines = [];
        foreach ((array) ($c['lines'] ?? []) as $l) {
            $broll = array_values(array_map(
                static fn (array $b): array => ['code' => $b['code'], 'shot_type' => $b['shot_type'] ?? null, 'description' => $b['description']],
                array_filter((array) ($l['broll'] ?? []), static fn (array $b): bool => $filled($b['description'] ?? null)),
            ));
            $lines[] = [
                'ref' => $l['ref'] ?? null,
                'number' => $l['number'],
                'cta' => (bool) ($l['cta'] ?? false),
                'shot_type' => $l['shot_type'] ?? null,
                'visual_description' => $filled($l['visual_description'] ?? null) ? $l['visual_description'] : null,
                'texts' => (object) $only($l['texts'] ?? []),
                'broll' => $broll,
                'images' => $imageOut((array) ($l['images'] ?? [])),
            ];
        }
        $d = $this->latestScriptDecision($version);
        $persona = isset($brief['persona']) && is_array($brief['persona']) ? $brief['persona'] : null;
        $angle = (array) ($brief['angle'] ?? []);

        return [
            'id' => $script->ulid,
            'number' => (int) ($c['script']['number'] ?? $script->number),
            'version' => $version->number,
            'sent_at' => $version->sent_at->toIso8601String(),
            'creator_name' => $creator->display_name,
            'languages' => $languages,
            'brief' => [
                'persona' => $persona === null ? null : ['code' => $persona['code'], 'title' => $persona['title'], 'color_key' => $persona['color_key']],
                'usps' => array_values(array_map(static fn (array $u): array => ['title' => $u['title'], 'color_key' => $u['color_key'], 'level' => $u['level']], (array) ($brief['usps'] ?? []))),
                // The angle only when the agency wrote it (on the script or as a persona angle). A line that came from the matrix
                // rationale is internal (source `matrix`) and is not sent.
                'angle' => in_array($angle['source'] ?? null, ['script', 'persona'], true) ? ($angle['value'] ?? null) : null,
                'duration_seconds' => isset($brief['duration_seconds']) ? (int) $brief['duration_seconds'] : null,
                'setting' => $brief['setting'] ?? null,
            ],
            'concept' => ScriptConcept::forClient($script, $c),
            'hooks' => $hooks,
            'lines' => $lines,
            'decision' => $d === null ? null : ['status' => $d->status, 'decided_at' => $d->recorded_at->toIso8601String()],
        ] + $this->facts($wave, ['kind' => 'script', 'id' => $script->id]);
    }
}
