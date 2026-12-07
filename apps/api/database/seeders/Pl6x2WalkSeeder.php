<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Brands\Models\Brand;
use App\Modules\Identity\Models\User;
use App\Modules\Portal\Features\ClientOnboardingEnabled;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Questionnaire\Services\BrandClientSettings;
use App\Modules\Portal\Services\BrandPortalAddress;
use App\Modules\Strategy\Features\CreatorsScriptsEnabled;
use App\Modules\Strategy\Features\HandoffEnabled;
use App\Modules\Strategy\Features\StrategyEnabled;
use App\Modules\Waves\Features\WavesEnabled;
use Database\Seeders\Support\OnboardingScenes;
use Database\Seeders\Support\StagingRows;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Pennant\Feature;
use RuntimeException;

/**
 * PL-6X.2 walk data, on top of the PL-6X.1 walk (which it runs first; Emil keeps his voice and video, Hana stays in editing). Throwaway databases
 * only: it refuses "catalyst" and "catalyst_demo" and any environment but local and testing. Every state is made by the product's own calls.
 *
 * What the walk finds:
 * - TEAM: Bolt Snacks has two client people, Dora (added by the agency) and one colleague she added; Quiet Brand has nobody invited yet; Bolt Food has Anna and Ben.
 * - QUESTIONNAIRE: half answered (Bolt Food), submitted (the other agency, Ines), unsent (Bolt Snacks), as in PL-6X.1.
 * - FILES: Bolt Food has two client files and two requests, one open ("Product photos") and one fulfilled ("Price list").
 * - KICK-OFF LINK: saved on Bolt Food, none on Bolt Snacks.
 *
 * FLAGS: the seeder switches the six walk flags OFF before it starts (the older seeders need that order) and leaves them ON when it is done.
 *
 * The password is NOT in this file: when `$password` is set (by `walk:seed-pl6x2 {password}`), every walk account of both agencies gets it after
 * the seed; otherwise the PL-3.2 walk password stays. Undo with {@see Pl6x2WalkCleanupSeeder} (BEFORE the PL-6X.1 clean-up).
 */
final class Pl6x2WalkSeeder extends Seeder
{
    public const string COLLEAGUE = 'colleague@pl6x2-walk.example';

    public const string KICKOFF = 'https://cal.example.com/pl6x2-kickoff';

    public const string QUIET_BRAND = 'Quiet Brand';

    /** The flags the walk stack runs with. */
    public const array FLAGS = [WavesEnabled::NAME, StrategyEnabled::NAME, CreatorsScriptsEnabled::NAME, HandoffEnabled::NAME, 'portal_enabled', ClientOnboardingEnabled::NAME];

    /** Set by the command for one run; never stored. */
    public static ?string $password = null;

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Pl6x2WalkSeeder is only allowed in local and testing environments.');
        }
        if (in_array(DB::connection()->getDatabaseName(), ['catalyst', 'catalyst_demo'], true)) {
            throw new RuntimeException('Pl6x2WalkSeeder never runs against the databases named "catalyst" or "catalyst_demo".');
        }

        // PL-6X.2 B3 (tech-debt row 128): the older walk seeders only work with the flags OFF (with `waves_enabled`, `strategy_enabled` and
        // `handoff_enabled` already on, Pl32WalkSeeder stops with "Invite this creator again from the campaign first"). The order is set
        // HERE, so it does not depend on what the operator did before: switch the walk flags off, seed, then leave them on.
        $this->flagsOff();
        $this->call(Pl6x1WalkSeeder::class);

        if (DB::table('file_requests')->exists() || DB::table('client_person_inviters')->exists()) {
            $this->say('PL-6X.2 walk data is already there.');
            $this->flagsOn();
            $this->setPasswords();

            return;
        }

        Feature::flushCache();
        Feature::activate(ClientOnboardingEnabled::NAME);
        $scenes = new OnboardingScenes;

        $agencyA = Agency::query()->where('slug', Pl32WalkSeeder::AGENCY_A_SLUG)->firstOrFail();
        $adminA = User::query()->where('email', Pl32WalkSeeder::ADMIN_EMAIL)->firstOrFail();
        $food = $this->brand($agencyA, 'Bolt Food');
        $snacks = $this->brand($agencyA, 'Bolt Snacks');

        // Two client people on one brand, one added by the other: Dora (agency) adds a colleague.
        $scenes->team($agencyA, $this->person($snacks, Pl42WalkSeeder::DORA), self::COLLEAGUE);
        // Files and requests on the half-answered brand, sent by Anna.
        $scenes->filesAndRequests($agencyA, $food, $adminA, $this->person($food, Pl42WalkSeeder::ANNA));
        // A brand with nobody invited yet: it has a portal address and no client person.
        $quiet = StagingRows::brand($agencyA, self::QUIET_BRAND, 'pl6x2-quiet-brand');
        app(BrandPortalAddress::class)->ensure($quiet);
        // The kick-off link: saved on Bolt Food, none on Bolt Snacks.
        app(BrandClientSettings::class)->setBookingUrl($food, $adminA, self::KICKOFF);

        $this->flagsOn();
        $this->setPasswords();
        $this->say('PL-6X.2 walk data: Bolt Snacks two client people (one added by Dora); Quiet Brand nobody invited; Bolt Food two client files, one open and one fulfilled request, a saved kick-off link (Bolt Snacks has none).');
    }

    private function flagsOff(): void
    {
        Feature::flushCache();
        foreach (self::FLAGS as $flag) {
            Feature::deactivate($flag);
        }
        Feature::flushCache();
    }

    private function flagsOn(): void
    {
        Feature::flushCache();
        foreach (self::FLAGS as $flag) {
            Feature::activate($flag);
        }
        Feature::flushCache();
    }

    /** The walk's agency accounts get the password the operator typed (only when one was given). */
    private function setPasswords(): void
    {
        if (self::$password === null || self::$password === '') {
            return;
        }
        DB::table('users')->where(static fn ($q) => $q->where('email', 'like', '%'.Pl32WalkSeeder::DOMAIN)->orWhere('email', 'like', '%'.Pl32WalkSeeder::DOMAIN_B))
            ->update(['password' => Hash::make(self::$password)]);
    }

    private function brand(Agency $agency, string $name): Brand
    {
        return Brand::query()->withoutGlobalScopes()->where('agency_id', $agency->id)->where('name', $name)->firstOrFail();
    }

    private function person(Brand $brand, string $email): ClientPerson
    {
        return ClientPerson::query()->withoutGlobalScopes()->where('brand_id', $brand->id)->where('email_normalized', mb_strtolower($email))->firstOrFail();
    }

    private function say(string $message): void
    {
        if ((new \ReflectionProperty($this, 'command'))->isInitialized($this)) {
            $this->command->info($message);
        }
    }
}
