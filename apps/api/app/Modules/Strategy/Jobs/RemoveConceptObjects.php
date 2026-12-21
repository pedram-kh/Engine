<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Jobs;

use App\Modules\Strategy\Services\ConceptImageStorage;
use App\Modules\Strategy\Services\ConceptService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use RuntimeException;

/**
 * Removes the stored pictures of a concept that IS deleted (tech-debt 233). Dispatched by {@see ConceptService::delete()} after its
 * transaction committed, never before: a concept that stays keeps its pictures. The rows are gone, so the keys travel with the job; they
 * hold ulids only. A missing object counts as removed, so a retry is safe. Out of tries, the job stands in `failed_jobs` with its keys.
 * Default queue.
 */
final class RemoveConceptObjects implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [10, 60, 600, 3600];

    /** @param  list<string>  $keys */
    public function __construct(public readonly array $keys) {}

    public function handle(): void
    {
        if (! ConceptImageStorage::deleteAll($this->keys)) {
            // Without a key: this message reaches the logs.
            throw new RuntimeException('Stored pictures of a deleted concept could not be removed ('.count($this->keys).' objects); the job tries again.');
        }
    }
}
