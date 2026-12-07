<?php

declare(strict_types=1);

namespace App\Modules\Portal\Questionnaire;

/**
 * PL-6X.1 ruling 6: the numbers of a Client file sent from the portal, in one place. Up to 300 MB (314,572,800 bytes), straight to the
 * object store in 16 MiB parts (the footage seam), ten files per question. The type is decided by the BYTES at the end; the name and the
 * declared type only choose which check runs.
 */
final class ClientFileLimits
{
    public const int MAX_BYTES = 314_572_800;

    public const int PART_URL_MINUTES = 15;

    public const int DOWNLOAD_URL_MINUTES = 5;

    public const int IDLE_DAYS = 2;

    /** A `completing` row older than this is picked up again (the process that set it died). */
    public const int STUCK_SECONDS = 60;

    public const int FILENAME_MAX = 255;

    /** A fulfilled request still takes "Add another file" for this many days after its fulfilment (A4). */
    public const int FULFILLED_DAYS = 14;

    /** The note a client may add to an upload for the agency (A3), in characters. */
    public const int NOTE_MAX = 500;

    /**
     * extension => [kind the bytes must be, mime to store, mimes a device may declare]
     *
     * @var array<string, array{0: string, 1: string, 2: list<string>}>
     */
    public const array TYPES = [
        'pdf' => ['pdf', 'application/pdf', ['application/pdf']],
        'docx' => ['docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', ['application/vnd.openxmlformats-officedocument.wordprocessingml.document']],
        'xlsx' => ['xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']],
        'jpg' => ['jpg', 'image/jpeg', ['image/jpeg']],
        'jpeg' => ['jpg', 'image/jpeg', ['image/jpeg']],
        'png' => ['png', 'image/png', ['image/png']],
        'gif' => ['gif', 'image/gif', ['image/gif']],
        'webp' => ['webp', 'image/webp', ['image/webp']],
        'zip' => ['zip', 'application/zip', ['application/zip', 'application/x-zip-compressed']],
    ];

    /** @var list<string> a device that declares nothing: the extension alone then chooses the check */
    public const array BLANK_MIME = ['', 'application/octet-stream'];
}
