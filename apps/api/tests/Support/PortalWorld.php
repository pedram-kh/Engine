<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Brands\Models\Brand;
use App\Modules\Creators\Models\Creator;
use App\Modules\Identity\Models\User;
use App\Modules\Portal\Models\WaveClientCreator;
use App\Modules\Portal\Services\BrandPortalAddress;
use App\Modules\Strategy\Models\WaveConcept;
use App\Modules\Strategy\Models\WaveCreator;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Waves\Models\Wave;
use App\Modules\Waves\Models\WaveMarket;
use Database\Seeders\Pl32WalkSeeder;
use Database\Seeders\Pl42WalkSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/**
 * PL-4.2: the walk world (Pl42WalkSeeder) as a test fixture. Anna (of the brand) signs in through the portal; the keys the portal uses
 * are read from the database. The four flags are on. Everything here is data the seeder made; nothing is written by the tests' own SQL.
 */
final class PortalWorld
{
    /**
     * @return array{agency: Agency, brand: Brand, wave: Wave, admin: User, manager: User, staff: User, otherAdmin: User, sk: string, nor: string, skId: int, norId: int, key: string, anna: PortalClient, creator: array<string, string>, concept: array<string, string>, script: array<string, string>}
     */
    public static function build(bool $signIn = true): array
    {
        // The walk seeder writes concept, script and creator images: onto an in-memory disk, never a real bucket (CI has none).
        Storage::fake('media');
        PortalFixtures::current()->seed(Pl42WalkSeeder::class);
        PortalFixtures::armed();
        Cache::flush();

        $agency = Agency::query()->where('slug', Pl32WalkSeeder::AGENCY_A_SLUG)->firstOrFail();
        $brand = Brand::query()->where('agency_id', $agency->id)->where('name', 'Bolt Food')->firstOrFail();
        $wave = Wave::query()->where('agency_id', $agency->id)->where('name', 'Scripts Wave 1')->firstOrFail();
        $market = static fn (string $code): WaveMarket => WaveMarket::withoutGlobalScopes()->where('wave_id', $wave->id)->where('code', $code)->firstOrFail();
        $key = (string) app(BrandPortalAddress::class)->ensure($brand)->public_key;

        $creator = [];
        foreach (WaveClientCreator::withoutGlobalScopes()->where('wave_id', $wave->id)->orderBy('id')->get() as $tick) {
            $name = (string) Creator::query()->whereKey($tick->creator_id)->value('display_name');
            $creator[$name] = $tick->ulid;
        }
        $concept = WaveConcept::withoutGlobalScopes()->where('wave_id', $wave->id)->orderBy('id')->pluck('ulid', 'title')->all();
        $script = [];
        foreach (WaveScript::withoutGlobalScopes()->where('wave_id', $wave->id)->whereNull('archived_at')->orderBy('number')->orderBy('id')->get() as $s) {
            $script[Creator::query()->whereKey($s->creator_id)->value('display_name').' '.$s->number] = $s->ulid;
        }

        $anna = new PortalClient(PortalFixtures::current());
        if ($signIn) {
            $anna->signIn($key, Pl42WalkSeeder::ANNA)->assertOk();
            app('auth')->forgetGuards();
        }

        return [
            'agency' => $agency, 'brand' => $brand, 'wave' => $wave,
            'admin' => User::query()->where('email', Pl32WalkSeeder::ADMIN_EMAIL)->firstOrFail(),
            'manager' => User::query()->where('email', Pl32WalkSeeder::MANAGER_EMAIL)->firstOrFail(),
            'staff' => User::query()->where('email', Pl32WalkSeeder::STAFF_EMAIL)->firstOrFail(),
            'otherAdmin' => User::query()->where('email', Pl32WalkSeeder::B_ADMIN_EMAIL)->firstOrFail(),
            'sk' => $market('SK')->ulid, 'nor' => $market('NOR')->ulid, 'skId' => $market('SK')->id, 'norId' => $market('NOR')->id,
            'key' => $key, 'anna' => $anna, 'creator' => $creator, 'concept' => $concept, 'script' => $script,
        ];
    }

    /** The slot of a creator (by display name) in the wave. */
    public static function slot(Wave $wave, string $name): WaveCreator
    {
        return WaveCreator::withoutGlobalScopes()->where('wave_id', $wave->id)->whereIn('creator_id', Creator::query()->where('display_name', $name)->select('id'))->firstOrFail();
    }
}
