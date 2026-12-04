<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Footage;

use Aws\Exception\AwsException;
use Aws\S3\S3Client;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * PL-6.3: {@see FootageStorage} on the `media` disk's S3 client (MinIO locally). Footage is private: no ACL, no public bucket; the only
 * way to a byte is a short-lived signed link minted for one person after the checks of the route.
 */
final class S3FootageStorage implements FootageStorage
{
    public function createMultipart(string $key, string $contentType): string
    {
        $out = $this->call(fn (S3Client $c, string $b) => $c->createMultipartUpload(['Bucket' => $b, 'Key' => $key, 'ContentType' => $contentType]));
        $id = $out['UploadId'] ?? null;
        if (! is_string($id) || $id === '') {
            throw new FootageStorageFailed('The store gave no upload id.');
        }

        return $id;
    }

    public function presignPart(string $key, string $uploadId, int $number, int $length, int $minutes): string
    {
        [$client, $bucket] = $this->client();
        try {
            $command = $client->getCommand('UploadPart', ['Bucket' => $bucket, 'Key' => $key, 'UploadId' => $uploadId, 'PartNumber' => $number, 'ContentLength' => $length]);

            return (string) $client->createPresignedRequest($command, '+'.$minutes.' minutes')->getUri();
        } catch (Throwable) {
            throw new FootageStorageFailed('A part link could not be made.');
        }
    }

    public function listParts(string $key, string $uploadId): ?array
    {
        $parts = [];
        $marker = 0;
        try {
            do {
                $out = $this->call(fn (S3Client $c, string $b) => $c->listParts(['Bucket' => $b, 'Key' => $key, 'UploadId' => $uploadId, 'MaxParts' => 1000, 'PartNumberMarker' => $marker]), notFound: true);
                if ($out === null) {
                    return null;
                }
                foreach ((array) ($out['Parts'] ?? []) as $p) {
                    $parts[(int) $p['PartNumber']] = ['size' => (int) $p['Size'], 'etag' => (string) $p['ETag']];
                }
                $marker = (int) ($out['NextPartNumberMarker'] ?? 0);
            } while (($out['IsTruncated'] ?? false) === true);
        } catch (FootageStorageFailed $e) {
            throw $e;
        }

        return $parts;
    }

    public function complete(string $key, string $uploadId, array $etags): void
    {
        ksort($etags);
        $list = [];
        foreach ($etags as $number => $etag) {
            $list[] = ['PartNumber' => $number, 'ETag' => $etag];
        }
        $this->call(fn (S3Client $c, string $b) => $c->completeMultipartUpload(['Bucket' => $b, 'Key' => $key, 'UploadId' => $uploadId, 'MultipartUpload' => ['Parts' => $list]]));
    }

    public function abort(string $key, string $uploadId): void
    {
        $this->call(fn (S3Client $c, string $b) => $c->abortMultipartUpload(['Bucket' => $b, 'Key' => $key, 'UploadId' => $uploadId]), notFound: true);
    }

    public function size(string $key): ?int
    {
        $out = $this->call(fn (S3Client $c, string $b) => $c->headObject(['Bucket' => $b, 'Key' => $key]), notFound: true);

        return $out === null ? null : (int) $out['ContentLength'];
    }

    public function readRange(string $key, int $start, int $length): string
    {
        $out = $this->call(fn (S3Client $c, string $b) => $c->getObject(['Bucket' => $b, 'Key' => $key, 'Range' => 'bytes='.$start.'-'.($start + $length - 1)]));

        return (string) $out['Body'];
    }

    public function delete(string $key): void
    {
        $this->call(fn (S3Client $c, string $b) => $c->deleteObject(['Bucket' => $b, 'Key' => $key]), notFound: true);
    }

    public function presignGet(string $key, int $minutes, ?string $disposition = null, ?string $contentType = null): string
    {
        [$client, $bucket] = $this->client();
        $args = ['Bucket' => $bucket, 'Key' => $key];
        if ($disposition !== null) {
            $args['ResponseContentDisposition'] = $disposition;
        }
        if ($contentType !== null) {
            $args['ResponseContentType'] = $contentType;
        }
        try {
            return (string) $client->createPresignedRequest($client->getCommand('GetObject', $args), '+'.$minutes.' minutes')->getUri();
        } catch (Throwable) {
            throw new FootageStorageFailed('A read link could not be made.');
        }
    }

    /** @return array{0: S3Client, 1: string} */
    private function client(): array
    {
        $disk = Storage::disk('media');
        if (! $disk instanceof AwsS3V3Adapter) {
            throw new FootageStorageFailed('The media disk is not an object store.');
        }
        /** @var S3Client $client */
        $client = $disk->getClient();

        return [$client, (string) $disk->getConfig()['bucket']];
    }

    /**
     * @param  callable(S3Client, string): mixed  $do
     * @return mixed null when `$notFound` and the store says the thing is not there
     */
    private function call(callable $do, bool $notFound = false): mixed
    {
        [$client, $bucket] = $this->client();
        try {
            return $do($client, $bucket);
        } catch (AwsException $e) {
            $code = (string) $e->getAwsErrorCode();
            if ($notFound && in_array($code, ['NoSuchUpload', 'NoSuchKey', 'NotFound', '404'], true)) {
                return null;
            }
            if ($notFound && $e->getStatusCode() === 404) {
                return null;
            }
            throw new FootageStorageFailed('The store refused the call ('.($code !== '' ? $code : 'error').').');
        } catch (Throwable) {
            throw new FootageStorageFailed('The store could not be reached.');
        }
    }
}
