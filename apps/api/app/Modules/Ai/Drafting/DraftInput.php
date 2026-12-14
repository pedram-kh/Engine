<?php

declare(strict_types=1);

namespace App\Modules\Ai\Drafting;

use App\Modules\Ai\Models\AiDraft;
use App\Modules\Ai\Provider\AiRequest;

/** One request ready to be sent, with what the log keeps of it and what is needed to read the answer. Lives only in memory. */
final readonly class DraftInput
{
    /**
     * @param  array<string, int>  $sentFields  field => characters
     * @param  array<string, array{int, int}>  $places  matrix: "P1:U2" => [persona id, usp id], the cells a draft may be written for
     * @param  array<string, mixed>  $checks  what the drafts of this run are checked against ({@see AiDraft::$checks})
     */
    public function __construct(
        public AiRequest $request,
        public array $sentFields,
        public string $basisHash,
        public int $maxItems,
        public array $places = [],
        public array $checks = [],
    ) {}
}
