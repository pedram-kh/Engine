<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Brands\Models\Brand;
use App\Modules\Identity\Models\User;
use App\Modules\Portal\Features\PortalEnabled;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Strategy\Features\CreatorsScriptsEnabled;
use App\Modules\Strategy\Features\StrategyEnabled;
use App\Modules\Waves\Features\WavesEnabled;
use Laravel\Pennant\Feature;
use Pest\TestSuite;
use RuntimeException;
use Tests\TestCase;

/** PL-4.1 — shared fixtures: the PL-1 world (agency, three roles, a brand, a second agency) and the four flags. */
final class PortalFixtures
{
    /** @return array{agency: Agency, brand: Brand, admin: User, manager: User, staff: User, otherAgency: Agency, otherBrand: Brand, otherAdmin: User} */
    public static function world(): array
    {
        return WaveFixtures::world();
    }

    /** The test case that is running now (a typed `test()`, which static analysis cannot see through). */
    public static function current(): TestCase
    {
        $case = TestSuite::getInstance()->test;
        if (! $case instanceof TestCase) {
            throw new RuntimeException('No Laravel test case is running.');
        }

        return $case;
    }

    public static function armed(): void
    {
        // Real listeners now send mail; keep the catcher in memory so no test dials a socket.
        // The sync queue runs the queued invitation inside the test, and Pennant (array driver) flushes its flags after any
        // processed job, which would switch the flags off mid-test. The queue is "null" here; PortalMailTest fakes Mail.
        config(['mail.mailers.portal_catcher' => ['transport' => 'array'], 'queue.default' => 'null']);
        Feature::activate(WavesEnabled::NAME);
        Feature::activate(StrategyEnabled::NAME);
        Feature::activate(CreatorsScriptsEnabled::NAME);
        Feature::activate(PortalEnabled::NAME);
    }

    public static function url(Agency $agency, Brand $brand, string $suffix = ''): string
    {
        return "/api/v1/agencies/{$agency->ulid}/brands/{$brand->ulid}/client-access".($suffix !== '' ? '/'.$suffix : '');
    }

    /** A person written straight to the table (made-up address on the reserved example.test domain). */
    public static function person(Brand $brand, string $name = 'Test Person', string $email = 'person@client.example.test', string $status = 'invited'): ClientPerson
    {
        return ClientPerson::query()->withoutGlobalScopes()->create([
            'agency_id' => $brand->agency_id,
            'brand_id' => $brand->id,
            'name' => $name,
            'email' => $email,
            'email_normalized' => strtolower($email),
            'status' => $status,
            'invited_at' => now(),
            'removed_at' => $status === 'removed' ? now() : null,
        ]);
    }
}
