<?php

declare(strict_types=1);

namespace App\Modules\Ai\Services;

use RuntimeException;

/** An AI request that is not carried out: an error code, the sentence a person reads, the HTTP status. Never holds text that was sent or written. */
final class AiRefused extends RuntimeException
{
    public const NO_LIMIT = 'ai.no_limit_set';

    public const BUDGET_USED = 'ai.budget_used';

    public const RUN_TOO_EXPENSIVE = 'ai.run_too_expensive';

    /** @param  array<string, mixed>|null  $meta */
    private function __construct(
        public readonly string $errorCode,
        string $title,
        public readonly int $status = 409,
        public readonly ?array $meta = null,
        /** Only for the run's line: the platform's and the agency's budget read the same to a person, not in the log. */
        private readonly ?string $logCode = null,
    ) {
        parent::__construct($title);
    }

    /** The word kept on the run's line. */
    public function logCode(): string
    {
        return $this->logCode ?? str_replace('ai.', '', $this->errorCode);
    }

    public static function noLimit(): self
    {
        return new self(self::NO_LIMIT, 'No spending limit is set yet.', 409, null, 'no_limit');
    }

    public static function budgetUsed(string $logCode): self
    {
        return new self(self::BUDGET_USED, 'This month\'s AI budget is used up. You can keep working by hand.', 409, null, $logCode);
    }

    public static function runTooExpensive(): self
    {
        return new self(self::RUN_TOO_EXPENSIVE, 'This draft could cost more than one draft may. Use less text or a shorter file.', 409, null, 'run_too_expensive');
    }

    public static function notSetUp(): self
    {
        return new self('ai.not_set_up', 'AI is not set up here.', 409);
    }

    public static function sectionApproved(): self
    {
        return new self('ai.section_approved', 'The client approved this. Change it by hand if you need to.', 409);
    }

    public static function nothingToGoOn(): self
    {
        return new self('ai.nothing_to_go_on', 'There is nothing to write a draft from yet.', 422);
    }

    public static function nothingToDraft(): self
    {
        return new self('ai.nothing_to_draft', 'Nothing is empty here: there is no place for a draft.', 409);
    }

    public static function notAPdf(): self
    {
        return new self('ai.file_not_pdf', 'Only one PDF can be sent.', 422);
    }

    public static function fileTooLarge(int $maxBytes): self
    {
        return new self('ai.file_too_large', 'This file is too large to send.', 422, ['max_bytes' => $maxBytes]);
    }

    public static function draftsMixed(): self
    {
        return new self('ai.drafts_mixed', 'Decide on the drafts of one page at a time.', 422);
    }

    public static function draftDecided(): self
    {
        return new self('ai.draft_decided', 'Somebody already decided on this draft. Reload the page.', 409);
    }

    public static function draftTooLong(): self
    {
        return new self('ai.draft_too_long', 'This draft is too long. Shorten it before accepting.', 422);
    }

    public static function draftHasCode(): self
    {
        return new self('ai.draft_has_code', 'This draft has an internal code in its text. Edit it before accepting.', 422);
    }

    public static function cellWritten(): self
    {
        return new self('ai.cell_written', 'A person wrote in this cell. A draft never replaces it.', 409);
    }

    /** @param  list<string>  $fields  the fields of the draft that have no free place */
    public static function placeTaken(array $fields): self
    {
        return new self('ai.place_taken', 'Somebody changed this script since the draft was written. Empty the marked fields, or ask for a new draft.', 409, ['fields' => $fields]);
    }

    public static function productNeeded(): self
    {
        return new self('ai.product_needed', 'Say in one line what the product is: nothing here names it.', 422);
    }

    public static function scriptNotDraft(): self
    {
        return new self('ai.script_not_draft', 'This script is in review, with the client or approved. Set it back to Draft, or change it by hand.', 409);
    }

    public static function scriptGone(): self
    {
        return new self('ai.script_gone', 'This script was archived or deleted.', 409);
    }

    /** A script names one concept: a draft whose concept was deleted cannot become one. */
    public static function conceptGone(): self
    {
        return new self('ai.concept_gone', 'The concept of this draft was deleted. Ask for a new draft.', 409);
    }

    public static function languageNotOffered(): self
    {
        return new self('ai.language_not_offered', 'AI does not translate into this language yet. Write it by hand.', 422);
    }

    public static function draftEmpty(): self
    {
        return new self('ai.draft_empty', 'There is no text left in this draft.', 422);
    }

    public static function limitNotSet(): self
    {
        return new self('ai.limit_not_set', 'This agency has no amount of its own.', 404);
    }
}
