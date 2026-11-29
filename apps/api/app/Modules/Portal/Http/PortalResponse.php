<?php

declare(strict_types=1);

namespace App\Modules\Portal\Http;

use Illuminate\Http\JsonResponse;

/**
 * The two answers every client-data route gives (PL-4.2 ruling 17). "Not found" is ONE fixed body with no id and no request id:
 * another brand's wave, another agency's wave, a section nobody shared, an unticked creator or concept, a malformed key and a
 * wave that does not exist are byte for byte the same answer. Nothing a client reads is cached.
 */
final class PortalResponse
{
    public const NO_STORE = 'private, no-store';

    public static function notFound(): JsonResponse
    {
        return new JsonResponse(
            ['errors' => [['status' => '404', 'code' => 'not_found', 'title' => 'Not found.']]],
            404,
            ['Cache-Control' => self::NO_STORE],
        );
    }

    /** @param array<string, mixed>|null $body */
    public static function data(?array $body): JsonResponse
    {
        return $body === null ? self::notFound() : new JsonResponse($body, 200, ['Cache-Control' => self::NO_STORE]);
    }
}
