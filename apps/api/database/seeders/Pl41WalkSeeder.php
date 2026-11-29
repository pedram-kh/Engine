<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Brands\Models\Brand;
use App\Modules\Identity\Models\User;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Services\BrandPortalAddress;
use App\Modules\Portal\Services\ClientPeopleService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * PL-4.1 — local data for the walk of client people and the portal sign-in. It RUNS {@see Pl32WalkSeeder} first (same agencies, same
 * logins) and then, through the service the screens call, gives the brand "Bolt Food" of Agency A:
 *
 *   - a portal address,
 *   - Ines (Invited), Marta (Active: signed in once, written straight to the table), Oskar (Access removed),
 *   - and the SAME address as Ines on the brand of Agency B (a second, unrelated person),
 *   - and (stage 2) a SECOND brand of Agency A, "Bolt Snacks", with Dora (Invited): the "another brand's link" check.
 *
 * Every address is made up, on the reserved `client.example.test` domain; nothing is ever sent (the mail guard would only allow the
 * local catcher outside production, and the portal flag is left OFF, so the invitation listener sends nothing). Touches no feature flag.
 *
 *     php artisan db:seed --class='Database\Seeders\Pl41WalkSeeder'
 *
 * GUARDED to local + testing, and refuses the database named `catalyst`. Idempotent. THROWAWAY DATABASES ONLY. Remove with
 * {@see Pl41WalkCleanupSeeder}.
 */
final class Pl41WalkSeeder extends Seeder
{
    public const string DOMAIN = '@client.example.test';

    public const string INES = 'ines'.self::DOMAIN;

    public const string MARTA = 'marta'.self::DOMAIN;

    public const string OSKAR = 'oskar'.self::DOMAIN;

    public const string DORA = 'dora'.self::DOMAIN;

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Pl41WalkSeeder is only allowed in local and testing environments.');
        }
        if (DB::connection()->getDatabaseName() === 'catalyst') {
            throw new RuntimeException('Pl41WalkSeeder never runs against the database named "catalyst".');
        }

        $this->call(Pl32WalkSeeder::class);

        $agencyA = Agency::query()->where('slug', Pl32WalkSeeder::AGENCY_A_SLUG)->firstOrFail();
        $agencyB = Agency::query()->where('slug', Pl32WalkSeeder::AGENCY_B_SLUG)->firstOrFail();
        $brandA = Brand::query()->where('agency_id', $agencyA->id)->where('name', 'Bolt Food')->firstOrFail();
        $brandB = Brand::query()->where('agency_id', $agencyB->id)->orderBy('id')->firstOrFail();
        $adminA = User::query()->where('email', Pl32WalkSeeder::ADMIN_EMAIL)->firstOrFail();
        $adminB = User::query()->where('email', Pl32WalkSeeder::B_ADMIN_EMAIL)->firstOrFail();

        if (ClientPerson::query()->withoutGlobalScopes()->where('brand_id', $brandA->id)->exists()) {
            $this->say('PL-4.1 walk data is already there.');

            return;
        }

        $service = app(ClientPeopleService::class);
        $address = app(BrandPortalAddress::class);
        $address->ensure($brandA);
        $address->ensure($brandB);
        $snacks = Brand::query()->where('agency_id', $agencyA->id)->where('name', 'Bolt Snacks')->first()
            ?? Brand::factory()->forAgency($agencyA->id)->create(['name' => 'Bolt Snacks', 'slug' => 'pl41-bolt-snacks', 'color' => 'orange']);
        $address->ensure($snacks);

        $ines = $service->add($agencyA, $brandA, $adminA, 'Ines Client', self::INES);
        $marta = $service->add($agencyA, $brandA, $adminA, 'Marta Client', self::MARTA);
        $oskar = $service->add($agencyA, $brandA, $adminA, 'Oskar Client', self::OSKAR);
        $service->removeAccess($agencyA, $brandA, $adminA, $oskar);
        // Marta has signed in once (no code was ever sent): active, as the list shows her.
        DB::table('client_people')->where('id', $marta->id)->update(['status' => ClientPerson::STATUS_ACTIVE, 'activated_at' => now()]);
        $service->add($agencyB, $brandB, $adminB, 'Ines (other agency)', self::INES);
        $service->add($agencyA, $snacks, $adminA, 'Dora Client', self::DORA);

        $this->say('PL-4.1 walk data: portal address '.$address->url($address->ensure($brandA)->public_key).' (Bolt Food), 3 people on it, the same address as Ines on Agency B, and a second brand (Bolt Snacks) with Dora: '.$address->url($address->ensure($snacks)->public_key).'.');
        $this->say('Sign-in codes are not sent anywhere: watch the local mail catcher, or read them from the test client. Flags are OFF.');
    }

    private function say(string $message): void
    {
        $this->command->info($message);
    }
}
