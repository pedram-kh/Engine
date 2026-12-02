<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Aws\S3\S3Client;
use Illuminate\Console\Command;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Start-up check of the object store behind the `media` disk, for a local stack (the walk stack runs it before it opens the API).
 *
 *   media:check-store
 *
 * Passes only when uploads from a browser can work: the disk is the S3 driver (MinIO locally), the bucket exists (it is created when the
 * environment is local and it is missing, as it is after a Docker volume was lost), and a probe object can be written, read and removed.
 * The `local` driver (`MEDIA_DISK_DRIVER=local`, for tests) cannot take a browser upload at all: the address it hands out has no route,
 * so every upload ends in "The upload failed. Try again." That is refused here with that sentence. Writes only its own probe key.
 */
final class CheckMediaStore extends Command
{
    protected $signature = 'media:check-store';

    protected $description = 'Check that the media object store takes browser uploads (S3/MinIO driver, bucket present, probe write)';

    public function handle(): int
    {
        $disk = Storage::disk('media');
        if (! $disk instanceof AwsS3V3Adapter) {
            $this->error('The media disk is the local-files driver (MEDIA_DISK_DRIVER=local). A browser upload cannot reach it: the upload address has no route, so every upload fails with "The upload failed. Try again." Unset MEDIA_DISK_DRIVER and start the object store.');

            return self::FAILURE;
        }

        /** @var S3Client $client */
        $client = $disk->getClient();
        $bucket = (string) ($disk->getConfig()['bucket'] ?? '');
        $this->line('object store bucket: '.$bucket);

        try {
            if (! $client->doesBucketExistV2($bucket)) {
                if (! $this->laravel->isLocal()) {
                    $this->error('The bucket "'.$bucket.'" is missing and this is not a local environment: nothing was created.');

                    return self::FAILURE;
                }
                $client->createBucket(['Bucket' => $bucket]);
                $this->line('The bucket was missing and has been created.');
            }
            $key = 'probe/'.bin2hex(random_bytes(8)).'.txt';
            $disk->put($key, 'ok');
            $same = $disk->get($key) === 'ok';
            $disk->delete($key);
            if (! $same) {
                $this->error('The probe object was written but read back different.');

                return self::FAILURE;
            }
        } catch (Throwable $e) {
            $this->error('The object store did not answer ('.class_basename($e).'). Is MinIO running (docker compose up -d minio minio-init)?');

            return self::FAILURE;
        }

        $this->info('The object store takes uploads.');

        return self::SUCCESS;
    }
}
