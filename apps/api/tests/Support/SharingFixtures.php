<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Portal\Models\ClientPerson;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

/** PL-4.2: the creators world with the portal flag on, and the agency-side sharing URLs and calls. */
final class SharingFixtures
{
    /** @return array<string, mixed> a CreatorFixtures::world() result with the four flags on */
    public static function world(): array
    {
        $w = CreatorFixtures::world();
        PortalFixtures::armed();

        return $w;
    }

    /** @param  array<string, mixed>  $w */
    public static function url(array $w, string $suffix = ''): string
    {
        return "/api/v1/agencies/{$w['agency']->ulid}/brands/{$w['brand']->ulid}/waves/{$w['wave']->ulid}/client-sharing".($suffix !== '' ? '/'.$suffix : '');
    }

    /**
     * @param  array<string, mixed>  $w
     * @return TestResponse<Response>
     */
    public static function section(array $w, string $section, ?string $market, bool $shared = true, ?string $as = 'manager'): TestResponse
    {
        return StrategyFixtures::call($w[$as ?? 'manager'], 'PUT', self::url($w, 'sections'), ['section' => $section, 'market' => $market, 'shared' => $shared]);
    }

    /**
     * @param  array<string, mixed>  $w
     * @return TestResponse<Response>
     */
    public static function creator(array $w, string $slotUlid, bool $on = true, string $as = 'manager'): TestResponse
    {
        return StrategyFixtures::call($w[$as], 'PUT', self::url($w, 'creators/'.$slotUlid), ['put_forward' => $on]);
    }

    /**
     * @param  array<string, mixed>  $w
     * @return TestResponse<Response>
     */
    public static function concept(array $w, string $conceptUlid, bool $on = true, string $as = 'manager'): TestResponse
    {
        return StrategyFixtures::call($w[$as], 'PUT', self::url($w, 'concepts/'.$conceptUlid), ['put_forward' => $on]);
    }

    /** @param  array<string, mixed>  $w */
    public static function person(array $w, string $email = 'anna@client.example.test'): ClientPerson
    {
        return PortalFixtures::person($w['brand'], 'Anna', $email);
    }
}
