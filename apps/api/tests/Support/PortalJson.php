<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Assert;
use Symfony\Component\HttpFoundation\Response;

/** Typed reads of a portal or agency JSON response for the PL-5.1 tests (a response body is `mixed` to the analyser). */
final class PortalJson
{
    /**
     * The list at `$path` (default `data`), each element an array.
     *
     * @param  TestResponse<Response>  $response
     * @return list<array<string, mixed>>
     */
    public static function rows(TestResponse $response, string $path = 'data'): array
    {
        $data = $response->json($path);
        Assert::assertIsArray($data, "No list at {$path}.");
        $out = [];
        foreach ($data as $row) {
            if (is_array($row)) {
                $out[] = $row;
            }
        }

        return $out;
    }

    /**
     * The one element of the list whose `$key` equals `$value`; the test fails when there is none.
     *
     * @param  TestResponse<Response>  $response
     * @return array<string, mixed>
     */
    public static function find(TestResponse $response, string $key, mixed $value, string $path = 'data'): array
    {
        foreach (self::rows($response, $path) as $row) {
            if (($row[$key] ?? null) === $value) {
                return $row;
            }
        }
        Assert::fail("No element with {$key} = ".json_encode($value).'.');
    }

    /** @param  TestResponse<Response>  $response */
    public static function body(TestResponse $response): string
    {
        return (string) $response->getContent();
    }
}
