<?php

declare(strict_types=1);

namespace App\Modules\Portal\Questionnaire;

/**
 * One question of the fixed questionnaire (PL-6X.1). Immutable; lives in code, never in the database.
 *
 * Kinds and the shape of `value`:
 *  - `people`  list of {name, role, email, client_person_id?}  (limits: `max`)
 *  - `single`  {choice: [one key], detail?: key, other?: text}  (`options`, optional `details`)
 *  - `multi`   {choice: [keys], other?: text}  (`options`, `max`)
 *  - `number`  {number: int|float}  (`min`, `max`)
 *  - `text`    {text: string}  (`max` characters)
 *  - `link`    {url: string}  (https only)
 *  - `rows`    list of rows of `fields` (field => max characters; a field whose name starts with `url_` must be https)  (`max` rows)
 *  - `file`    no value of its own: the files are Client files linked to the question (`files` limit)
 *
 * A question of any kind except `file` can also take files (`attachments`), like the proof upload of the claims question.
 */
final readonly class Question
{
    /**
     * @param  list<string>  $options
     * @param  list<string>  $details
     * @param  array<string, int>  $fields
     *                                      (`$fileType` is the Client file type the uploaded files get: brief, research, guidelines, assets, other)
     */
    public function __construct(
        public string $key,
        public string $section,
        public string $kind,
        public bool $required = true,
        public array $options = [],
        public array $details = [],
        public array $fields = [],
        public int $max = 0,
        public int $maxFiles = 0,
        public string $fileType = 'other',
        public bool $allowOther = false,
        public bool $skippable = false,
    ) {}

    public function takesFiles(): bool
    {
        return $this->maxFiles > 0;
    }
}
