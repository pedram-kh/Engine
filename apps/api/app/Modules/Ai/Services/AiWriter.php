<?php

declare(strict_types=1);

namespace App\Modules\Ai\Services;

use App\Core\Tenancy\TenancyContext;
use App\Modules\Ai\Drafting\Asked;
use App\Modules\Ai\Drafting\BadAnswer;
use App\Modules\Ai\Drafting\DraftInput;
use App\Modules\Ai\Drafting\DraftKind;
use App\Modules\Ai\Drafting\Place;
use App\Modules\Ai\Enums\AiDraftState;
use App\Modules\Ai\Enums\AiRunState;
use App\Modules\Ai\Models\AiDraft;
use App\Modules\Ai\Models\AiRun;
use App\Modules\Ai\Provider\AiAnswer;
use App\Modules\Ai\Provider\AiProvider;
use App\Modules\Ai\Provider\AiProviderFailure;
use App\Modules\Brands\Models\Brand;
use App\Modules\Brands\Models\BrandFile;
use App\Modules\Strategy\Models\WavePersona;
use App\Modules\Strategy\Models\WaveUsp;
use App\Modules\Strategy\Services\StrategyGuard;
use App\Modules\Strategy\Services\StrategyRuleViolation;
use App\Modules\Waves\Models\Wave;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Throwable;

/**
 * The work of one run, done by the job (PL-9.1). Everything is checked again here, because time passed since the button was pressed: the flag,
 * the provider, the brand, the client's approval. The request is built from what stands in the database NOW, the log gets its line BEFORE
 * anything is sent, and drafts are saved only when the whole answer passed the checks. However it ends, the run ends with a state, a code and
 * its cost; no exception leaves here, because a failed job's message is stored.
 */
final class AiWriter
{
    private const PAUSE_SECONDS = 3;

    public function __construct(
        private readonly AiProvider $provider,
        private readonly AiRuns $runs,
        private readonly AiLedger $ledger,
        private readonly AiSections $sections,
        private readonly TenancyContext $tenancy,
    ) {}

    /** What the person who asked said is not on the run's line: it comes with the job ({@see Asked}). */
    public function write(int $runId, ?string $product = null, ?string $speaker = null, ?int $seconds = null, bool $again = false): void
    {
        // Only one worker can take it, and only once.
        $taken = AiRun::query()->withoutGlobalScopes()->whereKey($runId)->where('state', AiRunState::Asked->value)
            ->update(['state' => AiRunState::Running->value, 'started_at' => now()]);
        if ($taken !== 1) {
            return;
        }
        $run = AiRun::query()->withoutGlobalScopes()->findOrFail($runId);

        $this->tenancy->runAs($run->agency_id, function () use ($run, $product, $speaker, $seconds, $again): void {
            $spent = new Spent;
            try {
                $this->attempt($run, $product, $speaker, $seconds, $again, $spent);
            } catch (AiRefused $e) {
                $this->runs->end($run->id, AiRunState::Refused, $e->logCode(), $spent->micros);
            } catch (StrategyRuleViolation $e) {
                $code = $e->errorCode === 'wave_script.language_not_in_market' ? 'language_not_in_market' : 'brand_archived';
                $this->runs->end($run->id, AiRunState::Refused, $code, $spent->micros);
            } catch (AiProviderFailure $e) {
                $this->runs->end($run->id, AiRunState::Failed, $e->failureCode, $spent->micros);
            } catch (BadAnswer $e) {
                Log::info('ai.run.bad_answer', ['run' => $run->ulid, 'rule' => $e->rule]);
                $this->runs->end($run->id, AiRunState::Failed, 'bad_answer', $spent->micros);
            } catch (Throwable $e) {
                Log::error('ai.run.error', ['run' => $run->ulid, 'exception' => $e::class]);
                $this->runs->end($run->id, AiRunState::Failed, 'internal_error', $spent->calling ? null : $spent->micros);
            }
        });
    }

    private function attempt(AiRun $run, ?string $product, ?string $speaker, ?int $seconds, bool $again, Spent $spent): void
    {
        if (! $run->kind->isOn()) {
            $this->runs->end($run->id, AiRunState::Failed, 'switched_off', 0);

            return;
        }
        // Another provider or model has another price than the one the cost was judged by.
        if ($this->provider->unavailable() !== null || $this->provider->name() !== $run->provider || $this->provider->model() !== $run->model) {
            $this->runs->end($run->id, AiRunState::Failed, 'settings_changed', 0);

            return;
        }

        $brand = Brand::query()->withTrashed()->findOrFail($run->brand_id);
        $wave = Wave::query()->findOrFail($run->wave_id);
        $place = Place::of($run);
        if ($place->key() !== $run->place) {
            throw AiRefused::scriptGone();
        }
        StrategyGuard::assertBrandWritable($brand);
        $closed = AiSections::closed($wave, $run->kind, $place);
        if ($closed !== null) {
            throw $closed;
        }

        $pdf = $this->pdf($run, $brand);
        $handler = $this->sections->handler($run->kind);
        $input = $handler->compose($brand, $wave, $place, new Asked($run->concept, $product, $speaker, $seconds, $pdf !== null, $pdf, $again));
        $run->update(['sent_fields' => $input->sentFields, 'basis_hash' => $input->basisHash]);

        $price = $this->provider->price();
        $tokens = $pdf === null ? $input->request->maxTextTokens() : $this->provider->countInput($input->request);
        $once = $price->cost($tokens, $input->request->maxOutputTokens);
        if ($once > $run->set_aside_micros) {
            throw AiRefused::runTooExpensive();
        }

        $rows = $this->rows($run, $input, $handler, $once, $spent);
        $this->save($run, $wave, $place, $rows, $input->checks, $spent);
    }

    /** @return list<array{content: array<string, mixed>, persona_id?: int, usp_id?: int}> */
    private function rows(AiRun $run, DraftInput $input, DraftKind $handler, int $once, Spent $spent): array
    {
        $price = $this->provider->price();
        while (true) {
            $run->attempts++;
            $run->save();

            try {
                $spent->calling = true;
                $answer = $this->provider->complete($input->request);
                $spent->calling = false;
                $spent->micros += $price->cost($answer->inputTokens, $answer->outputTokens);
                $run->update(['input_tokens' => $run->input_tokens + $answer->inputTokens, 'output_tokens' => $run->output_tokens + $answer->outputTokens]);

                if ($answer->outcome === AiAnswer::REFUSED) {
                    throw new AiProviderFailure('model_refused');
                }
                if ($answer->outcome !== AiAnswer::COMPLETE) {
                    throw new BadAnswer('cut');
                }

                return $handler->read($answer->text, $input);
            } catch (AiProviderFailure $e) {
                $spent->micros += $spent->calling && $e->maybeBilled ? $once : 0;
                $spent->calling = false;
                if (! $e->retryable || ! self::mayTryAgain($run, $spent, $once)) {
                    throw $e;
                }
                Sleep::for(self::PAUSE_SECONDS)->seconds();
            } catch (BadAnswer $e) {
                if (! self::mayTryAgain($run, $spent, $once)) {
                    throw $e;
                }
            }
        }
    }

    /** One second attempt, and only inside what was set aside: the limit holds even when everything goes wrong. */
    private static function mayTryAgain(AiRun $run, Spent $spent, int $once): bool
    {
        return $run->attempts < 2 && $spent->micros + $once <= $run->set_aside_micros;
    }

    /**
     * @param  list<array{content: array<string, mixed>, persona_id?: int, usp_id?: int}>  $rows
     * @param  array<string, mixed>  $checks
     */
    private function save(AiRun $run, Wave $wave, Place $place, array $rows, array $checks, Spent $spent): void
    {
        DB::transaction(function () use ($run, $wave, $place, $rows, $checks, $spent): void {
            $locked = StrategyGuard::lockWave($wave);
            $current = AiRun::query()->whereKey($run->id)->lockForUpdate()->firstOrFail();
            if ($current->state !== AiRunState::Running) {
                return;   // closed by the sweep while the answer was on its way: its cost is counted, its drafts are not wanted
            }
            $place = $place->again();   // under the wave lock every writer of a script takes: deleted, archived or sent to review since?
            $closed = AiSections::closed($locked, $run->kind, $place);
            if ($closed !== null) {
                throw $closed;
            }

            // A USP or a persona deleted while the model was writing: its drafts have no place any more.
            $usps = WaveUsp::query()->where('wave_id', $locked->id)->pluck('id')->all();
            $personas = WavePersona::query()->where('wave_id', $locked->id)->pluck('id')->all();
            $rows = array_values(array_filter($rows, static fn (array $r): bool => (! isset($r['usp_id']) || in_array($r['usp_id'], $usps, true))
                && (! isset($r['persona_id']) || in_array($r['persona_id'], $personas, true))));
            if ($rows === []) {
                throw AiRefused::nothingToDraft();
            }

            // The new answer takes the place of the drafts nobody decided on.
            $place->only(AiDraft::query())->where('wave_id', $locked->id)->where('kind', $run->kind->value)->where('state', AiDraftState::Proposed->value)
                ->update(['state' => AiDraftState::Replaced->value, 'decided_at' => now()]);
            foreach ($rows as $i => $row) {
                AiDraft::query()->create([
                    'agency_id' => $run->agency_id, 'run_id' => $run->id, 'wave_id' => $locked->id, 'kind' => $run->kind,
                    'usp_id' => $row['usp_id'] ?? null, 'persona_id' => $row['persona_id'] ?? null, 'position' => $i + 1, 'content' => $row['content'],
                    'checks' => $checks, 'state' => AiDraftState::Proposed,
                ] + $place->columns());
            }
            $this->ledger->settle($current, $spent->micros, agencyPays: true);
            $current->update(['state' => AiRunState::Done, 'finished_at' => now(), 'cost_micros' => $spent->micros]);
        });
    }

    private function pdf(AiRun $run, Brand $brand): ?string
    {
        if ($run->brand_file_id === null) {
            return null;
        }
        $file = BrandFile::query()->where('brand_id', $brand->id)->find($run->brand_file_id);   // deleted since: not sent
        $disk = Storage::disk('media');
        if ($file === null || ! $disk->exists($file->storage_key) || $disk->size($file->storage_key) > AiRuns::FILE_MAX_BYTES) {
            throw new AiProviderFailure('file_gone');
        }
        $bytes = (string) $disk->get($file->storage_key);
        if (! str_starts_with($bytes, '%PDF-')) {
            throw new AiProviderFailure('file_not_pdf');
        }

        return $bytes;
    }
}
