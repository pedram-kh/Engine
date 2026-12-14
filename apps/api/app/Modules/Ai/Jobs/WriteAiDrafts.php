<?php

declare(strict_types=1);

namespace App\Modules\Ai\Jobs;

use App\Modules\Ai\Enums\AiRunState;
use App\Modules\Ai\Services\AiRuns;
use App\Modules\Ai\Services\AiWriter;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * One AI run in the background (PL-9.1). Connection `database_ai`, queue `ai`, read only by its own worker
 * (`queue:work database_ai --queue=ai --tries=1 --timeout=600`, docs/runbooks/production-queue-worker.md), so a slow answer never holds up
 * mails and an erasure never waits for a draft. One try: {@see AiWriter} does its own single retry inside the money that was set aside.
 * The payload is the run's id and, for a script or a translation (PL-9.2), what the person who asked said: one line that names the product, who
 * speaks, how long the video is, whether to translate again. Those are not written on the run's line, so the payload is stored ENCRYPTED, in `jobs` and in `failed_jobs`.
 */
final class WriteAiDrafts implements ShouldBeEncrypted, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public const CONNECTION = 'database_ai';

    public const QUEUE = 'ai';

    /** Seconds. `config/queue.php` `database_ai.retry_after` MUST stay above this, and two answers of the provider must fit in it. */
    public const TIMEOUT = 600;

    public int $tries = 1;

    public int $timeout = self::TIMEOUT;

    public bool $failOnTimeout = true;

    public function __construct(
        public readonly int $runId,
        public readonly ?string $product = null,
        public readonly ?string $speaker = null,
        public readonly ?int $seconds = null,
        public readonly bool $again = false,
    ) {
        $this->onConnection(self::CONNECTION);
        $this->onQueue(self::QUEUE);
    }

    public function handle(AiWriter $writer): void
    {
        $writer->write($this->runId, $this->product, $this->speaker, $this->seconds, $this->again);
    }

    public function failed(?Throwable $exception): void
    {
        // Class name only: an exception message could carry a piece of a text. Whether the provider bills it is unknown: all of it counts.
        Log::error('ai.job.failed', ['run_id' => $this->runId, 'exception' => $exception === null ? null : $exception::class]);
        app(AiRuns::class)->end($this->runId, AiRunState::Failed, 'worker_stopped', null);
    }
}
