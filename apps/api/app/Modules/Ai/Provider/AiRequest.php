<?php

declare(strict_types=1);

namespace App\Modules\Ai\Provider;

/**
 * One request to a model (PL-9.1, plan §6). Two parts that never mix: `instructions` are ours, fixed in the code; `data` is everything a
 * client or an agency person wrote, labelled field by field. No tools, no links, no memory: text in, text out. Lives only in memory.
 */
final readonly class AiRequest
{
    /** @param  array<string, mixed>  $schema  the JSON shape the answer must have */
    public function __construct(
        public string $instructions,
        public string $data,
        public array $schema,
        public int $maxOutputTokens,
        /** The bytes of the one PDF a person picked, or null. */
        public ?string $pdf = null,
    ) {}

    /**
     * An upper bound of what the TEXT can count as: a piece of text a model counts is never shorter than one byte. The shape is sent too.
     * A PDF is not in here: its size says nothing about its pages, so the provider counts it ({@see AiProvider::countInput()}).
     */
    public function maxTextTokens(): int
    {
        return strlen($this->instructions) + strlen($this->data) + strlen((string) json_encode($this->schema)) + 1000;
    }
}
