<?php

declare(strict_types=1);

namespace App\Modules\Ai\Services;

use App\Modules\Ai\Enums\AiDraftState;
use App\Modules\Ai\Models\AiDraft;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Facades\Audit;
use App\Modules\Brands\Models\Brand;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Services\StrategyGuard;
use App\Modules\Waves\Models\Wave;
use App\Modules\Waves\Models\WaveMarket;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What a PERSON does with drafts: change one, accept some, throw some away (PL-9.1, ruling Q3: nothing is ever accepted without a person).
 * All of it under the wave lock every strategy write takes. Accepting is all or nothing: one draft that cannot be used, and none is.
 */
final class AiDecisions
{
    public function __construct(private readonly AiSections $sections) {}

    /** @param  array<string, mixed>  $changes  only the fields that were sent */
    public function edit(Brand $brand, Wave $wave, string $draftUlid, array $changes): AiDraft
    {
        StrategyGuard::assertBrandWritable($brand);

        return DB::transaction(function () use ($wave, $draftUlid, $changes): AiDraft {
            $locked = StrategyGuard::lockWave($wave);
            $draft = $this->waiting($locked, [$draftUlid])->firstOrFail();
            $before = $draft->content ?? [];
            $after = array_intersect_key($changes, $before) + $before;
            // One field at a time can be shortened: another that came too long stays as it is. What a person typed must fit.
            $left = array_values(array_filter($draft->tooLong(), static fn (string $field): bool => $after[$field] === $before[$field]));
            $content = $this->sections->handler($draft->kind)->validated($after, $left);
            if ($content !== $before) {
                $draft->update(['content' => $content, 'edited_at' => now()]);
            }

            return $draft;
        });
    }

    /**
     * @param  list<string>  $ulids
     * @return Collection<int, AiDraft>
     */
    public function accept(Brand $brand, Wave $wave, User $actor, array $ulids): Collection
    {
        StrategyGuard::assertBrandWritable($brand);

        return StrategyGuard::retryOnClash(fn (): Collection => DB::transaction(function () use ($brand, $wave, $actor, $ulids): Collection {
            $locked = StrategyGuard::lockWave($wave);
            $drafts = $this->waiting($locked, $ulids);
            /** @var AiDraft $first */
            $first = $drafts->firstOrFail();
            if ($drafts->contains(static fn (AiDraft $d): bool => $d->kind !== $first->kind || $d->market_id !== $first->market_id)) {
                throw AiRefused::draftsMixed();
            }
            if (AiSections::approved($locked, $first->kind, $first->market_id)) {
                throw AiRefused::sectionApproved();
            }
            if ($drafts->contains(static fn (AiDraft $d): bool => $d->tooLong() !== [])) {
                throw AiRefused::draftTooLong();
            }
            if ($drafts->contains(static fn (AiDraft $d): bool => $d->internalCodes() !== [])) {
                throw AiRefused::draftHasCode();
            }

            $market = $first->market_id === null ? null : WaveMarket::query()->findOrFail($first->market_id);
            $this->sections->handler($first->kind)->accept($brand, $locked, $market, $actor, $drafts);
            foreach ($drafts as $draft) {
                $draft->fill([
                    'state' => $draft->edited_at === null ? AiDraftState::Accepted : AiDraftState::AcceptedEdited,
                    'decided_by_user_id' => $actor->id, 'decided_at' => now(),
                ])->save();
            }
            Audit::log(
                action: AuditAction::AiDraftsAccepted,
                actor: $actor,
                subject: $locked,
                // Literal keys on purpose (AuditPayloadKeysGuardTest reads them statically): ulids, a word, a number. Never a text.
                metadata: ['wave' => $locked->ulid, 'market' => $market?->ulid, 'ai_kind' => $first->kind->value, 'ai_drafts' => $drafts->pluck('ulid')->all()],
                agencyId: $locked->agency_id,
            );

            return $drafts;
        }));
    }

    /**
     * @param  list<string>  $ulids
     * @return Collection<int, AiDraft>
     */
    public function throwAway(Brand $brand, Wave $wave, User $actor, array $ulids): Collection
    {
        StrategyGuard::assertBrandWritable($brand);

        return DB::transaction(function () use ($wave, $actor, $ulids): Collection {
            $locked = StrategyGuard::lockWave($wave);
            $drafts = $this->waiting($locked, $ulids);
            foreach ($drafts as $draft) {
                $draft->update(['state' => AiDraftState::ThrownAway, 'decided_by_user_id' => $actor->id, 'decided_at' => now()]);
            }
            Audit::log(
                action: AuditAction::AiDraftsThrownAway,
                actor: $actor,
                subject: $locked,
                metadata: ['wave' => $locked->ulid, 'ai_drafts' => $drafts->pluck('ulid')->all()],
                agencyId: $locked->agency_id,
            );

            return $drafts;
        });
    }

    /**
     * The drafts asked for, all of this wave and all still waiting, in their order. One unknown: 404. One decided: refused.
     *
     * @param  list<string>  $ulids
     * @return Collection<int, AiDraft>
     */
    private function waiting(Wave $locked, array $ulids): Collection
    {
        $ulids = array_values(array_unique($ulids));
        $drafts = AiDraft::query()->where('wave_id', $locked->id)->where('agency_id', $locked->agency_id)->whereIn('ulid', $ulids)
            ->orderBy('position')->orderBy('id')->lockForUpdate()->get();
        if ($drafts->isEmpty() || $drafts->count() !== count($ulids)) {
            throw (new ModelNotFoundException)->setModel(AiDraft::class);
        }
        if ($drafts->contains(static fn (AiDraft $d): bool => $d->state !== AiDraftState::Proposed || $d->content === null)) {
            throw AiRefused::draftDecided();
        }

        return $drafts->toBase();
    }
}
