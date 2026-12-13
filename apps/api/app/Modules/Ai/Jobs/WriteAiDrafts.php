<?php

declare(strict_types=1);

namespace App\Modules\Ai\Jobs;

use App\Modules\Ai\Enums\AiRunState;
use App\Modules\Ai\Services\AiRuns;
use App\Modules\Ai\Services\AiWriter;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * One AI run in the background (PL-9.1). Connection `database_ai`, queue `ai`, read only by its own worker
 * (`queue:work database_ai --queue=ai --tries=1 --timeout=600`, docs/runbooks/production-queue-worker.md), so a slow answer never holds up
 * mails and an erasure never waits for a draft. One try: {@see AiWriter} does its own single retry inside the money that was set aside.
 * The payload is the run's id, never a text.
 */
final class WriteAiDrafts implements ShouldQueue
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

    public function __construct(public readonly int $runId)
    {
        $this->onConnection(self::CONNECTION);
        $this->onQueue(self::QUEUE);
    }

    public function handle(AiWriter $writer): void
    {
        $writer->write($this->runId);
    }

    public function failed(?Throwable $exception): void
    {
        // Class name only: an exception message could carry a piece of a text. Whether the provider bills it is unknown: all of it counts.
        Log::error('ai.job.failed', ['run_id' => $this->runId, 'exception' => $exception === null ? null : $exception::class]);
        app(AiRuns::class)->end($this->runId, AiRunState::Failed, 'worker_stopped', null);
    }
}
