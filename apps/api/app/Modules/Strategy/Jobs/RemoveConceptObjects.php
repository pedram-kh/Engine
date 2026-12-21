<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Jobs;

use App\Modules\Strategy\Services\ConceptImageService;
use App\Modules\Strategy\Services\ConceptImageStorage;
use App\Modules\Strategy\Services\ConceptService;
use App\Modules\Strategy\Services\ScriptImages;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use RuntimeException;

/**
 * Removes stored pictures whose rows ARE deleted: of a whole concept (tech-debt 233, {@see ConceptService::delete()}), one picture of a
 * concept (tech-debt 235, {@see ConceptImageService::delete()}) or pictures of a script (tech-debt 236, {@see ScriptImages}). Dispatched after the transaction committed, never before: what stays keeps its
 * pictures. The rows are gone, so the keys travel with the job; they hold ulids only. A missing object counts as removed, so a retry is safe. Out of tries, the job stands in `failed_jobs` with its keys.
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
            throw new RuntimeException('Deleted stored pictures could not be removed ('.count($this->keys).' objects); the job tries again.');
        }
    }
}
