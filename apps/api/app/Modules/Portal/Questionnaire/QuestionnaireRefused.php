<?php

declare(strict_types=1);

namespace App\Modules\Portal\Questionnaire;

use RuntimeException;

/**
 * A plain refusal of the questionnaire (PL-6X.1): an HTTP status, a stable machine code and, for a conflict, an allow-listed body.
 * `not_found` (404) is the one fixed 404 of the portal; the controllers turn it into the fixed body.
 */
final class QuestionnaireRefused extends RuntimeException
{
    public const NOT_FOUND = 'not_found';

    public const ANSWER_CHANGED = 'answer_changed';

    public const ANSWER_TOO_LONG = 'answer_too_long';

    public const ANSWER_NOT_A_CHOICE = 'answer_not_a_choice';

    public const ANSWER_NOT_A_NUMBER = 'answer_not_a_number';

    public const ANSWER_NOT_A_LINK = 'answer_not_a_link';

    public const ANSWER_TOO_MANY_ROWS = 'answer_too_many_rows';

    public const ANSWER_INVALID = 'answer_invalid';

    public const FILE_TOO_LARGE = 'file_too_large';

    public const FILE_EMPTY = 'file_empty';

    public const FILE_TYPE_NOT_ALLOWED = 'file_type_not_allowed';

    public const FILE_LIMIT_REACHED = 'file_limit_reached';

    public const QUESTION_TAKES_NO_FILE = 'question_takes_no_file';

    public const FILE_NOT_STORED = 'file_not_stored';

    public const STORAGE_UNAVAILABLE = 'storage_unavailable';

    public const NO_CLIENT_PERSON = 'no_client_person';

    public const TOO_MANY_INVITATIONS = 'too_many_invitations';

    public const BOOKING_URL_INVALID = 'booking_url_invalid';

    public const COMMENT_LIMIT = 'comment_limit';

    /** @param  array<string, mixed>  $meta  ids, codes and the allow-listed conflict body only */
    public function __construct(public readonly int $status, public readonly string $errorCode, string $message, public readonly array $meta = [])
    {
        parent::__construct($message);
    }

    public static function notFound(): self
    {
        return new self(404, self::NOT_FOUND, 'Not found.');
    }
}
