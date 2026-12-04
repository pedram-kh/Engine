<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Footage;

/**
 * PL-6.3: the object store as footage needs it: a multipart upload the creator's device writes to directly, a check of what landed,
 * and a signed link to read it. One seam, so the tests run against an in-memory store and the proof against MinIO runs the SAME
 * contract. Every method throws {@see FootageStorageFailed} when the store cannot be reached or refuses; nothing here ever puts a link
 * in a log, an exception message or an audit row.
 */
interface FootageStorage
{
    /** @return string the multipart upload id */
    public function createMultipart(string $key, string $contentType): string;

    /** A link the device PUTs exactly `$length` bytes of part `$number` to. */
    public function presignPart(string $key, string $uploadId, int $number, int $length, int $minutes): string;

    /**
     * What the store holds for the upload, by part number; null when the upload does not exist (any more).
     *
     * @return array<int, array{size: int, etag: string}>|null
     */
    public function listParts(string $key, string $uploadId): ?array;

    /** @param  array<int, string>  $etags  part number => etag */
    public function complete(string $key, string $uploadId, array $etags): void;

    /** Aborting an upload that is already gone is success. */
    public function abort(string $key, string $uploadId): void;

    /** The size of the finished object; null when there is none. */
    public function size(string $key): ?int;

    /** Bytes `$start` to `$start + $length - 1` of the finished object (fewer at the end). */
    public function readRange(string $key, int $start, int $length): string;

    /** Deleting an object that is already gone is success. */
    public function delete(string $key): void;

    /** A signed read link. `$disposition` and `$contentType` override the response headers. */
    public function presignGet(string $key, int $minutes, ?string $disposition = null, ?string $contentType = null): string;
}
