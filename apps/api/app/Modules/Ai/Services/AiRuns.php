<?php

declare(strict_types=1);

namespace App\Modules\Ai\Services;

use App\Modules\Ai\Drafting\Asked;
use App\Modules\Ai\Drafting\Instructions;
use App\Modules\Ai\Drafting\Place;
use App\Modules\Ai\Enums\AiKind;
use App\Modules\Ai\Enums\AiRunState;
use App\Modules\Ai\Jobs\WriteAiDrafts;
use App\Modules\Ai\Models\AiRun;
use App\Modules\Ai\Provider\AiProvider;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Facades\Audit;
use App\Modules\Brands\Models\Brand;
use App\Modules\Brands\Models\BrandFile;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Services\StrategyGuard;
use App\Modules\Waves\Models\Wave;
use Illuminate\Support\Facades\DB;

/**
 * Asking for a draft, and ending a run (PL-9.1 and 9.2, plan §4 and §5). Nothing is sent here: the question is judged, its highest possible cost is
 * set aside and a job is queued. A run that the limits refuse leaves its line in the log and nothing else.
 */
final class AiRuns
{
    /** The largest PDF that is sent. */
    public const FILE_MAX_BYTES = 20 * 1024 * 1024;

    public function __construct(
        private readonly AiProvider $provider,
        private readonly AiLedger $ledger,
        private readonly AiSections $sections,
    ) {}

    /**
     * @return array{run: AiRun, started: bool} `started` false: one was already going and this is that one
     *
     * @throws AiRefused
     */
    public function ask(AiKind $kind, Brand $brand, Wave $wave, Place $place, Asked $asked, User $actor, ?BrandFile $file = null): array
    {
        StrategyGuard::assertBrandWritable($brand);
        if ($this->provider->unavailable() !== null) {
            throw AiRefused::notSetUp();
        }
        if ($file !== null) {
            self::assertSendable($file);
        }

        $out = DB::transaction(function () use ($kind, $brand, $wave, $place, $asked, $actor, $file): array {
            $locked = StrategyGuard::lockWave($wave);

            $going = $place->only(AiRun::query())->where('wave_id', $locked->id)->where('kind', $kind->value)->whereIn('state', AiRunState::going())->first();
            if ($going !== null) {
                return ['run' => $going, 'started' => false, 'refused' => null];
            }
            $closed = AiSections::closed($locked, $kind, $place);
            if ($closed !== null) {
                throw $closed;
            }

            // Built once to judge its size; the job builds it again from what stands in the database then. The text is not kept.
            $input = $this->sections->handler($kind)->compose($brand, $locked, $place, $asked);
            $once = $this->provider->price()->cost($input->request->maxTextTokens(), $input->request->maxOutputTokens);

            $refused = null;
            $aside = ['month' => null, 'micros' => 0];
            try {
                // Enough for a second attempt. With a PDF nobody knows its cost yet: everything one run may cost is kept back, and the job
                // lets the provider count it before it is sent.
                $aside = $this->ledger->setAside($locked->agency_id, $once, $file !== null ? PHP_INT_MAX : 2 * $once);
            } catch (AiRefused $e) {
                $refused = $e;
            }

            $run = AiRun::query()->create([
                'agency_id' => $locked->agency_id, 'brand_id' => $brand->id, 'wave_id' => $locked->id, 'concept_id' => $asked->concept?->id, 'kind' => $kind,
                'state' => $refused === null ? AiRunState::Asked : AiRunState::Refused, 'failure_code' => $refused?->logCode(),
                'asked_by_user_id' => $actor->id, 'asked_at' => now(), 'finished_at' => $refused === null ? null : now(),
                'provider' => $this->provider->name(), 'model' => $this->provider->model(), 'instructions_version' => Instructions::VERSION,
                'brand_file_id' => $file?->id, 'usage_month' => $aside['month'], 'set_aside_micros' => $aside['micros'], 'place' => $place->key(),
            ] + $place->columns());
            if ($refused === null) {
                Audit::log(
                    action: AuditAction::AiRunAsked,
                    actor: $actor,
                    subject: $run,
                    // Literal keys on purpose (AuditPayloadKeysGuardTest reads them statically): ulids, words, a flag.
                    metadata: [
                        'wave' => $locked->ulid, 'market' => $place->market?->ulid, 'ai_kind' => $kind->value, 'with_file' => $file !== null,
                        'wave_creator' => $place->slot?->ulid, 'script' => $place->script?->ulid, 'concept' => $asked->concept?->ulid, 'language' => $place->language,
                    ],
                    agencyId: $locked->agency_id,
                );
            }

            return ['run' => $run, 'started' => $refused === null, 'refused' => $refused];
        });

        if ($out['refused'] !== null) {
            throw $out['refused'];   // after the commit, so the line stays
        }
        if ($out['started']) {
            WriteAiDrafts::dispatch($out['run']->id, $asked->product, $asked->speaker, $asked->seconds, $asked->again)->afterCommit();
        }

        return ['run' => $out['run'], 'started' => $out['started']];
    }

    /**
     * Ends a run that gives no drafts. Does nothing when the run already ended, so a late job and the sweep cannot both count its cost.
     *
     * @param  int|null  $costMicros  null: nobody knows, so everything that was set aside counts
     */
    public function end(int $runId, AiRunState $state, string $code, ?int $costMicros): bool
    {
        return DB::transaction(function () use ($runId, $state, $code, $costMicros): bool {
            $run = AiRun::query()->whereKey($runId)->lockForUpdate()->first();
            if ($run === null || ! $run->state->isGoing()) {
                return false;
            }
            $cost = $costMicros ?? $run->set_aside_micros;
            $this->ledger->settle($run, $cost, agencyPays: false);
            $run->update(['state' => $state, 'failure_code' => $code, 'finished_at' => now(), 'cost_micros' => $cost]);

            return true;
        });
    }

    private static function assertSendable(BrandFile $file): void
    {
        if ($file->mime_type !== 'application/pdf') {
            throw AiRefused::notAPdf();
        }
        if ($file->size_bytes > self::FILE_MAX_BYTES) {
            throw AiRefused::fileTooLarge(self::FILE_MAX_BYTES);
        }
    }
}
