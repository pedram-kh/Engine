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
     * @param  array<string, array{int, int}>  $places  matrix: "P1:U2" => [persona id, usp id], the cells a draft may be written for; concepts: "P1" => [persona id, 0], "U2" => [0, usp id]
     * @param  array<string, mixed>  $checks  what the drafts of this run are checked against ({@see AiDraft::$checks})
     * @param  list<string>  $words  concepts: the product names that were sent; scripts: what the answer is for (`hook_1`, `lines`, `seconds_30`)
     * @param  array<int, string>  $fields  translation: the number a text was sent with => the field of the draft it belongs to
     */
    public function __construct(
        public AiRequest $request,
        public array $sentFields,
        public string $basisHash,
        public int $maxItems,
        public array $places = [],
        public array $checks = [],
        public array $words = [],
        public array $fields = [],
    ) {}
}
