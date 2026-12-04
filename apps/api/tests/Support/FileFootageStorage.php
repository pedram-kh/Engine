<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Strategy\Footage\FootageStorage;
use App\Modules\Strategy\Footage\FootageStorageFailed;

/**
 * PL-6.3: the footage store of the two-connection lock proofs: the parent test and a child process must see the SAME store, so the
 * state is files in a throwaway directory (never an object store, never a network). Same contract as {@see FakeFootageStorage}.
 */
final class FileFootageStorage implements FootageStorage
{
    public function __construct(private readonly string $root)
    {
        foreach (['uploads', 'objects'] as $d) {
            if (! is_dir($root.'/'.$d)) {
                mkdir($root.'/'.$d, 0777, true);
            }
        }
    }

    public function createMultipart(string $key, string $contentType): string
    {
        $id = 'up-'.bin2hex(random_bytes(6));
        mkdir($this->root.'/uploads/'.$id, 0777, true);
        file_put_contents($this->root.'/uploads/'.$id.'/_key', $key);

        return $id;
    }

    public function presignPart(string $key, string $uploadId, int $number, int $length, int $minutes): string
    {
        return "https://store.test/{$key}?part={$number}&X-Amz-Signature=".FakeFootageStorage::CANARY.'-PUT';
    }

    public function putPart(string $uploadId, int $number, string $bytes): void
    {
        file_put_contents($this->root.'/uploads/'.$uploadId.'/'.$number, $bytes);
    }

    public function listParts(string $key, string $uploadId): ?array
    {
        $dir = $this->root.'/uploads/'.$uploadId;
        if (! is_dir($dir) || (string) @file_get_contents($dir.'/_key') !== $key) {
            return null;
        }
        $out = [];
        foreach (glob($dir.'/[0-9]*') ?: [] as $file) {
            $out[(int) basename($file)] = ['size' => (int) filesize($file), 'etag' => md5_file($file) ?: ''];
        }

        return $out;
    }

    public function complete(string $key, string $uploadId, array $etags): void
    {
        $dir = $this->root.'/uploads/'.$uploadId;
        if (! is_dir($dir)) {
            throw new FootageStorageFailed('no such upload');
        }
        ksort($etags);
        $all = '';
        foreach ($etags as $n => $etag) {
            $part = (string) @file_get_contents($dir.'/'.$n);
            if (md5($part) !== $etag) {
                throw new FootageStorageFailed('bad part');
            }
            $all .= $part;
        }
        file_put_contents($this->objectPath($key), $all);
        $this->rmdir($dir);
    }

    public function abort(string $key, string $uploadId): void
    {
        $this->rmdir($this->root.'/uploads/'.$uploadId);
    }

    public function size(string $key): ?int
    {
        return is_file($this->objectPath($key)) ? (int) filesize($this->objectPath($key)) : null;
    }

    public function readRange(string $key, int $start, int $length): string
    {
        return substr((string) @file_get_contents($this->objectPath($key)), $start, $length);
    }

    public function delete(string $key): void
    {
        @unlink($this->objectPath($key));
    }

    public function presignGet(string $key, int $minutes, ?string $disposition = null, ?string $contentType = null): string
    {
        return "https://store.test/{$key}?X-Amz-Signature=".FakeFootageStorage::CANARY.'-GET';
    }

    public function hasObject(string $key): bool
    {
        return is_file($this->objectPath($key));
    }

    public function openUploads(): int
    {
        return count(glob($this->root.'/uploads/*', GLOB_ONLYDIR) ?: []);
    }

    public function uploadIdFor(string $key): ?string
    {
        foreach (glob($this->root.'/uploads/*', GLOB_ONLYDIR) ?: [] as $dir) {
            if ((string) @file_get_contents($dir.'/_key') === $key) {
                return basename($dir);
            }
        }

        return null;
    }

    public function root(): string
    {
        return $this->root;
    }

    private function objectPath(string $key): string
    {
        return $this->root.'/objects/'.md5($key);
    }

    private function rmdir(string $dir): void
    {
        foreach (glob($dir.'/*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($dir);
    }
}
