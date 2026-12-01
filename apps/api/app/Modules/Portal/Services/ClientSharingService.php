<?php

declare(strict_types=1);

namespace App\Modules\Portal\Services;

use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Facades\Audit;
use App\Modules\Brands\Models\Brand;
use App\Modules\Identity\Models\User;
use App\Modules\Portal\Enums\ShareSection;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Models\ClientSectionView;
use App\Modules\Portal\Models\WaveClientConcept;
use App\Modules\Portal\Models\WaveClientCreator;
use App\Modules\Portal\Models\WaveClientShare;
use App\Modules\Strategy\Enums\ConceptStatus;
use App\Modules\Strategy\Models\WaveConcept;
use App\Modules\Strategy\Models\WaveCreator;
use App\Modules\Strategy\Services\ConceptVersions;
use App\Modules\Strategy\Services\StrategyGuard;
use App\Modules\Strategy\Services\StrategyStepState;
use App\Modules\Strategy\Services\StrategyTrackerSync;
use App\Modules\Strategy\Services\WaveCreatorService;
use App\Modules\Waves\Models\Wave;
use App\Modules\Waves\Models\WaveMarket;
use Illuminate\Support\Facades\DB;

/**
 * What the agency shares with a brand's people (PL-4.2, S3). Three kinds of row: a SECTION is on for a wave (USPs) or a market
 * (the other five); a CREATOR is put forward (a tick); a CONCEPT is put forward (a tick). Nothing is visible until the agency
 * switches it on; off deletes the row (the audit row is the history). Every change runs in one transaction under the wave's row
 * lock, and an archived brand is read-only. Audit payloads are literal arrays of ids and enum words.
 *
 * Ruling 2: Scripts can be on only while Creators is on for that market, so switching Creators off switches Scripts off with it.
 * Ruling 18 (not here): sharing is never copied with a wave; Replace removes the tick ({@see WaveCreatorService});
 * deleting a concept or removing a creator removes the tick (the foreign keys cascade); archiving a script hides it at once (the view reads live scripts only).
 */
final class ClientSharingService
{
    public function setSection(Brand $brand, Wave $wave, User $actor, ShareSection $section, ?string $marketUlid, bool $shared): void
    {
        StrategyGuard::assertBrandWritable($brand);

        DB::transaction(function () use ($brand, $wave, $actor, $section, $marketUlid, $shared): void {
            $locked = StrategyGuard::lockWave($wave);
            $market = $this->market($locked, $section, $marketUlid);

            if ($shared) {
                if ($section === ShareSection::Scripts && ! $this->isOn($locked, ShareSection::Creators, $market)) {
                    throw ClientSharingViolation::scriptsNeedCreators();
                }
                $this->switchOn($brand, $locked, $actor, $section, $market);

                return;
            }

            $this->switchOff($locked, $actor, $section, $market);
            if ($section === ShareSection::Creators) {
                // Scripts hang under their creator: they go off with Creators (ruling 2).
                $this->switchOff($locked, $actor, ShareSection::Scripts, $market);
            }
        });
    }

    public function setCreator(Brand $brand, Wave $wave, User $actor, string $slotUlid, bool $putForward): void
    {
        StrategyGuard::assertBrandWritable($brand);

        DB::transaction(function () use ($brand, $wave, $actor, $slotUlid, $putForward): void {
            $locked = StrategyGuard::lockWave($wave);
            $slot = WaveCreator::query()->where('wave_id', $locked->id)->where('ulid', $slotUlid)->firstOrFail();
            $market = WaveMarket::query()->findOrFail($slot->market_id);
            $existing = WaveClientCreator::query()->where('wave_creator_id', $slot->id)->first();

            if ($putForward && $existing === null) {
                WaveClientCreator::query()->create([
                    'agency_id' => $locked->agency_id, 'brand_id' => $brand->id, 'wave_id' => $locked->id, 'market_id' => $slot->market_id,
                    'wave_creator_id' => $slot->id, 'creator_id' => $slot->creator_id,
                    'put_forward_by_user_id' => $actor->id, 'put_forward_at' => now(),
                ]);
                Audit::log(
                    action: AuditAction::WaveClientCreatorPutForward,
                    actor: $actor,
                    subject: $slot,
                    after: ['wave' => $locked->ulid, 'market' => $market->ulid, 'wave_creator' => $slot->ulid],
                    agencyId: $locked->agency_id,
                );
            } elseif (! $putForward && $existing !== null) {
                $existing->delete();
                Audit::log(
                    action: AuditAction::WaveClientCreatorWithdrawn,
                    actor: $actor,
                    subject: $slot,
                    after: ['wave' => $locked->ulid, 'market' => $market->ulid, 'wave_creator' => $slot->ulid],
                    agencyId: $locked->agency_id,
                );
            }
        });
    }

    public function setConcept(Brand $brand, Wave $wave, User $actor, string $conceptUlid, bool $putForward): void
    {
        StrategyGuard::assertBrandWritable($brand);

        // The tracker choke point: a concept that goes back to awaiting (a changed concept put forward again) moves the step (F1).
        StrategyTrackerSync::transaction($wave, $actor, [StrategyStepState::CONCEPTS], function () use ($brand, $wave, $actor, $conceptUlid, $putForward): void {
            $locked = StrategyGuard::lockWave($wave);
            $concept = WaveConcept::query()->where('wave_id', $locked->id)->where('ulid', $conceptUlid)->firstOrFail();
            $market = WaveMarket::query()->findOrFail($concept->market_id);
            $existing = WaveClientConcept::query()->where('concept_id', $concept->id)->first();

            if ($putForward && $existing === null) {
                WaveClientConcept::query()->create([
                    'agency_id' => $locked->agency_id, 'brand_id' => $brand->id, 'wave_id' => $locked->id, 'market_id' => $concept->market_id,
                    'concept_id' => $concept->id, 'put_forward_by_user_id' => $actor->id, 'put_forward_at' => now(),
                ]);
                // PL-5.1 (ruling 6): what the client sees is a frozen copy. Put forward again after a change: a new copy, back to awaiting.
                $latest = ConceptVersions::latest($concept);
                if ($latest === null || $latest->content_hash !== ConceptVersions::liveHash($concept)) {
                    ConceptVersions::make($locked, $concept, $actor, 'tick');
                    if ($latest !== null && $concept->status !== ConceptStatus::Awaiting) {
                        $concept->status = ConceptStatus::Awaiting;
                        $concept->save();
                    }
                }
                Audit::log(
                    action: AuditAction::WaveClientConceptPutForward,
                    actor: $actor,
                    subject: $concept,
                    after: ['wave' => $locked->ulid, 'market' => $market->ulid, 'concept' => $concept->ulid],
                    agencyId: $locked->agency_id,
                );
            } elseif (! $putForward && $existing !== null) {
                $existing->delete();
                Audit::log(
                    action: AuditAction::WaveClientConceptWithdrawn,
                    actor: $actor,
                    subject: $concept,
                    after: ['wave' => $locked->ulid, 'market' => $market->ulid, 'concept' => $concept->ulid],
                    agencyId: $locked->agency_id,
                );
            }
        });
    }

    /**
     * What is shared, for the agency's panel (any agency role). IDs and words only; no client text.
     *
     * @return array<string, mixed>
     */
    public function state(Wave $wave): array
    {
        $shares = WaveClientShare::query()->where('wave_id', $wave->id)->get();
        $marketsOf = static fn (ShareSection $s, int $marketId): ?WaveClientShare => $shares->first(static fn (WaveClientShare $r): bool => $r->section === $s->value && $r->market_id === $marketId);
        $creators = WaveClientCreator::query()->where('wave_id', $wave->id)->pluck('wave_creator_id')->flip();
        $concepts = WaveClientConcept::query()->where('wave_id', $wave->id)->pluck('concept_id')->flip();
        $slots = WaveCreator::query()->where('wave_id', $wave->id)->orderBy('slot')->get()->groupBy('market_id');
        $conceptRows = WaveConcept::query()->where('wave_id', $wave->id)->orderBy('position')->orderBy('id')->get()->groupBy('market_id');

        // The seen record: per section (and market), who of the brand's people read it and when. Names are the agency's own client list.
        $seen = ClientSectionView::query()->where('wave_id', $wave->id)->orderBy('first_seen_at')->get();
        $people = ClientPerson::query()->whereIn('id', $seen->pluck('client_person_id')->unique())->get()->keyBy('id');
        $seenOf = static fn (string $section, ?int $marketId): array => $seen->filter(static fn (ClientSectionView $v): bool => $v->section === $section && $v->market_id === $marketId && $people->has($v->client_person_id))
            ->map(static fn (ClientSectionView $v): array => ['person' => $people->get($v->client_person_id)?->ulid, 'name' => $people->get($v->client_person_id)?->name, 'first_seen_at' => $v->first_seen_at->toIso8601String(), 'last_seen_at' => $v->last_seen_at->toIso8601String(), 'views' => $v->views])->values()->all();

        $markets = [];
        foreach (WaveMarket::query()->where('wave_id', $wave->id)->orderBy('position')->orderBy('id')->get() as $market) {
            $sections = [];
            foreach (ShareSection::cases() as $s) {
                if ($s->perMarket()) {
                    $sections[$s->value] = $marketsOf($s, $market->id) !== null;
                }
            }
            $markets[] = [
                'id' => $market->ulid,
                'code' => $market->code,
                'name' => $market->name,
                'sections' => $sections,
                'seen' => collect(ShareSection::cases())->filter(static fn (ShareSection $s): bool => $s->perMarket())->mapWithKeys(static fn (ShareSection $s): array => [$s->value => $seenOf($s->value, $market->id)])->all(),
                'creators' => $slots->get($market->id, collect())->map(static fn (WaveCreator $c): array => ['id' => $c->ulid, 'slot_code' => $c->slot_code, 'put_forward' => $creators->has($c->id)])->values()->all(),
                'concepts' => $conceptRows->get($market->id, collect())->map(static fn (WaveConcept $c): array => ['id' => $c->ulid, 'number' => $c->position, 'put_forward' => $concepts->has($c->id)])->values()->all(),
            ];
        }

        return [
            'wave' => ['id' => $wave->ulid],
            'usps' => $shares->contains(static fn (WaveClientShare $r): bool => $r->section === ShareSection::Usps->value),
            'usps_seen' => $seenOf(ShareSection::Usps->value, null),
            'markets' => $markets,
        ];
    }

    private function market(Wave $wave, ShareSection $section, ?string $marketUlid): ?WaveMarket
    {
        if (! $section->perMarket()) {
            if ($marketUlid !== null) {
                throw ClientSharingViolation::wrongMarket();
            }

            return null;
        }
        if ($marketUlid === null) {
            throw ClientSharingViolation::wrongMarket();
        }

        return WaveMarket::query()->where('wave_id', $wave->id)->where('ulid', $marketUlid)->firstOrFail();
    }

    private function isOn(Wave $wave, ShareSection $section, ?WaveMarket $market): bool
    {
        return WaveClientShare::query()->where('wave_id', $wave->id)->where('section', $section->value)
            ->when($market === null, static fn ($q) => $q->whereNull('market_id'), static fn ($q) => $q->where('market_id', $market?->id))
            ->exists();
    }

    private function switchOn(Brand $brand, Wave $wave, User $actor, ShareSection $section, ?WaveMarket $market): void
    {
        if ($this->isOn($wave, $section, $market)) {
            return;
        }
        WaveClientShare::query()->create([
            'agency_id' => $wave->agency_id, 'brand_id' => $brand->id, 'wave_id' => $wave->id, 'section' => $section->value,
            'market_id' => $market?->id, 'shared_by_user_id' => $actor->id, 'shared_at' => now(),
        ]);
        Audit::log(
            action: AuditAction::WaveClientShareOn,
            actor: $actor,
            subject: $wave,
            after: ['wave' => $wave->ulid, 'section' => $section->value, 'market' => $market?->ulid],
            agencyId: $wave->agency_id,
        );
    }

    private function switchOff(Wave $wave, User $actor, ShareSection $section, ?WaveMarket $market): void
    {
        $deleted = WaveClientShare::query()->where('wave_id', $wave->id)->where('section', $section->value)
            ->when($market === null, static fn ($q) => $q->whereNull('market_id'), static fn ($q) => $q->where('market_id', $market?->id))
            ->delete();
        if ($deleted === 0) {
            return;
        }
        Audit::log(
            action: AuditAction::WaveClientShareOff,
            actor: $actor,
            subject: $wave,
            after: ['wave' => $wave->ulid, 'section' => $section->value, 'market' => $market?->ulid],
            agencyId: $wave->agency_id,
        );
    }
}
