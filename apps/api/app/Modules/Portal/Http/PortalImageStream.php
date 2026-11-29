<?php

declare(strict_types=1);

namespace App\Modules\Portal\Http;

use Illuminate\Contracts\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Response;

/**
 * The one way an image leaves the API for the brand's people (PL-4.2): streamed, never a link to the storage, never kept by a browser or
 * a proxy (`no-store`), shown in the page (`inline`), never guessed by the browser (`nosniff`). A miss in any form is the fixed 404.
 */
final class PortalImageStream
{
    /**
     * @param  array{key: string, thumb: string|null, mime: string, name: string}|null  $image
     */
    public static function image(?array $image, Filesystem $disk, bool $thumbnail): Response
    {
        $key = $image === null ? null : ($thumbnail ? $image['thumb'] : $image['key']);
        if ($image === null || $key === null) {
            return PortalResponse::notFound();
        }

        return self::send($disk, $key, $thumbnail ? 'image/jpeg' : $image['mime'], $thumbnail ? 'thumbnail.jpg' : (string) preg_replace('/[^A-Za-z0-9._ -]/', '_', $image['name']));
    }

    public static function photo(?string $path, Filesystem $disk): Response
    {
        if ($path === null || $path === '') {
            return PortalResponse::notFound();
        }
        $mime = match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'jpg', 'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            'gif' => 'image/gif',
            default => 'image/png',
        };

        return self::send($disk, $path, $mime, 'photo');
    }

    private static function send(Filesystem $disk, string $key, string $mime, string $name): Response
    {
        $stream = $disk->exists($key) ? $disk->readStream($key) : null;
        if (! is_resource($stream)) {
            return PortalResponse::notFound();
        }

        return response()->stream(static function () use ($stream): void {
            fpassthru($stream);
            fclose($stream);
        }, 200, [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
            'Content-Disposition' => 'inline; filename="'.$name.'"',
        ]);
    }
}
