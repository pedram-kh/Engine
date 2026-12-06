<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Strategy\Footage\FootageStorage;
use App\Modules\Strategy\Footage\FootageStorageFailed;

/**
 * PL-6.3: an in-memory object store with the contract of {@see FootageStorage}: multipart uploads, parts, a finished object, delete,
 * and a signed-looking link that carries a CANARY. Every test that looks at a log, an audit row, a notification or a response body
 * for a leaked link searches for {@see self::CANARY}. CI has no MinIO; the MinIO contract test runs the same contract locally.
 */
final class FakeFootageStorage implements FootageStorage
{
    public const string CANARY = 'SIGNED-URL-CANARY';

    /** @var array<string, array{key: string, parts: array<int, string>}> */
    public array $uploads = [];

    /** @var array<string, string> key => bytes */
    public array $objects = [];

    /** @var list<string> every call, in order, as "method key" (no link ever) */
    public array $calls = [];

    public bool $down = false;

    /** A test hook run each time the size of an object is read (the moment between "parts assembled" and "file created"); null by default. */
    public ?\Closure $onSize = null;

    private int $next = 1;

    public function createMultipart(string $key, string $contentType): string
    {
        $this->guard('createMultipart', $key);
        $id = 'upload-'.$this->next++;
        $this->uploads[$id] = ['key' => $key, 'parts' => []];

        return $id;
    }

    public function presignPart(string $key, string $uploadId, int $number, int $length, int $minutes): string
    {
        $this->guard('presignPart', $key);

        return "https://store.test/{$key}?partNumber={$number}&uploadId={$uploadId}&len={$length}&X-Amz-Signature=".self::CANARY.'-PUT';
    }

    /** The device's part PUT, done by the test. */
    public function putPart(string $uploadId, int $number, string $bytes): string
    {
        $this->uploads[$uploadId]['parts'][$number] = $bytes;

        return md5($bytes);
    }

    public function listParts(string $key, string $uploadId): ?array
    {
        $this->guard('listParts', $key);
        if (! isset($this->uploads[$uploadId]) || $this->uploads[$uploadId]['key'] !== $key) {
            return null;
        }
        $out = [];
        foreach ($this->uploads[$uploadId]['parts'] as $n => $bytes) {
            $out[$n] = ['size' => strlen($bytes), 'etag' => md5($bytes)];
        }

        return $out;
    }

    public function complete(string $key, string $uploadId, array $etags): void
    {
        $this->guard('complete', $key);
        if (! isset($this->uploads[$uploadId])) {
            throw new FootageStorageFailed('no such upload');
        }
        ksort($etags);
        $all = '';
        foreach ($etags as $n => $etag) {
            $part = $this->uploads[$uploadId]['parts'][$n] ?? null;
            if ($part === null || md5($part) !== $etag) {
                throw new FootageStorageFailed('bad part');
            }
            $all .= $part;
        }
        $this->objects[$key] = $all;
        unset($this->uploads[$uploadId]);
    }

    public function abort(string $key, string $uploadId): void
    {
        $this->guard('abort', $key);
        unset($this->uploads[$uploadId]);
    }

    public function size(string $key): ?int
    {
        $this->guard('size', $key);
        if ($this->onSize !== null) {
            ($this->onSize)($key);
        }

        return isset($this->objects[$key]) ? strlen($this->objects[$key]) : null;
    }

    public function readRange(string $key, int $start, int $length): string
    {
        $this->guard('readRange', $key);

        return substr($this->objects[$key] ?? '', $start, $length);
    }

    public function delete(string $key): void
    {
        $this->guard('delete', $key);
        unset($this->objects[$key]);
    }

    public function presignGet(string $key, int $minutes, ?string $disposition = null, ?string $contentType = null): string
    {
        $this->guard('presignGet', $key);

        return "https://store.test/{$key}?expires={$minutes}&X-Amz-Signature=".self::CANARY.'-GET'.($disposition !== null ? '&cd='.rawurlencode($disposition) : '');
    }

    /** A finished object put straight in (a clip that "was uploaded earlier"). */
    public function putObject(string $key, string $bytes): void
    {
        $this->objects[$key] = $bytes;
    }

    public function uploadIdFor(string $key): ?string
    {
        foreach ($this->uploads as $id => $u) {
            if ($u['key'] === $key) {
                return (string) $id;
            }
        }

        return null;
    }

    public function called(string $method): int
    {
        return count(array_filter($this->calls, static fn (string $c): bool => str_starts_with($c, $method.' ')));
    }

    public function openUploads(): int
    {
        return count($this->uploads);
    }

    private function guard(string $method, string $key): void
    {
        $this->calls[] = $method.' '.$key;
        if ($this->down) {
            throw new FootageStorageFailed('store down');
        }
    }
}
