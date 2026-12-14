<?php

declare(strict_types=1);

namespace App\Modules\Ai\Drafting;

use App\Modules\Ai\Enums\AiKind;
use App\Modules\Ai\Models\AiDraft;
use App\Modules\Ai\Models\AiRun;
use App\Modules\Ai\Services\AiRefused;
use App\Modules\Brands\Models\Brand;
use App\Modules\Identity\Models\User;
use App\Modules\Waves\Models\Wave;
use Illuminate\Support\Collection;

/** What differs between the kinds of drafts (PL-9.1, PL-9.2): what is sent, how the answer is read, and what accepting does. */
interface DraftKind
{
    /** Fields of a draft a person does not change on the draft. */
    public const FIXED = ['usps', 'duration_seconds'];

    public function kind(): AiKind;

    /**
     * Reads the fields of the list ({@see SentFields}) and builds the request. Writes and sends nothing.
     *
     * @throws AiRefused when there is nothing to write from, or no place for a draft
     */
    public function compose(Brand $brand, Wave $wave, Place $place, Asked $asked): DraftInput;

    /**
     * The fingerprint of what the drafts of this run are about, as it stands now: another one than the run's means "changed after this was
     * written". What came out of the same run is not a change of its basis.
     */
    public function basisNow(Wave $wave, Place $place, AiRun $run): string;

    /**
     * The model's answer as rows for `ai_drafts` (content, and for a cell its persona and USP).
     *
     * @return list<array{content: array<string, mixed>, persona_id?: int, usp_id?: int}>
     *
     * @throws BadAnswer
     */
    public function read(string $answer, DraftInput $input): array;

    /**
     * The same rules as typing by hand, for a person's edit of a draft and again when it is accepted.
     *
     * @param  array<string, mixed>  $content
     * @param  list<string>  $mayBeLong  fields whose length is not judged: an edit leaves another field of the draft too long as it was
     * @return array<string, mixed>
     */
    public function validated(array $content, array $mayBeLong = []): array;

    /**
     * The fields of a waiting draft whose place is not free any more: a person wrote there since, or the hook or the line is gone. Such a draft is
     * shown with these fields marked, and cannot be accepted until they are emptied: a draft never replaces what a person wrote.
     *
     * @return list<string>
     */
    public function taken(AiDraft $draft): array;

    /**
     * Puts accepted drafts into the live tables through the SAME service as typing by hand. Called inside the transaction that holds the wave
     * lock; throws to undo everything.
     *
     * @param  Collection<int, AiDraft>  $drafts
     */
    public function accept(Brand $brand, Wave $wave, Place $place, User $actor, Collection $drafts): void;
}
