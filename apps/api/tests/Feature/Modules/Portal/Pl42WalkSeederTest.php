<?php

declare(strict_types=1);

use App\Modules\Portal\Features\PortalEnabled;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Models\WaveClientConcept;
use App\Modules\Portal\Models\WaveClientCreator;
use App\Modules\Portal\Models\WaveClientShare;
use Database\Seeders\Pl42WalkCleanupSeeder;
use Database\Seeders\Pl42WalkSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Laravel\Pennant\Feature;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(fn () => Storage::fake('media'));

/** PL-4.2 S11: the walk world. Made-up addresses only, flags untouched, nothing sent, idempotent, removable, guarded. */
it('seeds the shared wave, the ticks, four people, two other waves and the markers; idempotent; nothing sent; flag off', function (): void {
    Mail::fake();
    $this->seed(Pl42WalkSeeder::class);

    $shares = WaveClientShare::query()->withoutGlobalScopes()->get();
    expect($shares->where('section', 'usps')->count())->toBe(3) // Scripts Wave 1 and the two other waves
        ->and($shares->where('section', 'scripts')->count())->toBe(1)
        ->and($shares->where('section', 'creators')->count())->toBe(2) // SK and the Nordics
        ->and(WaveClientCreator::query()->withoutGlobalScopes()->count())->toBe(3)
        ->and(WaveClientConcept::query()->withoutGlobalScopes()->count())->toBe(3);

    $people = ClientPerson::query()->withoutGlobalScopes()->get();
    expect($people)->toHaveCount(4)
        ->and($people->pluck('email_normalized')->every(fn ($e) => str_ends_with($e, '@client.example.test')))->toBeTrue()
        ->and($people->pluck('brand_id')->unique())->toHaveCount(3)
        ->and($people->pluck('agency_id')->unique())->toHaveCount(2)
        ->and(Feature::active(PortalEnabled::NAME))->toBeFalse();
    Mail::assertNothingSent();
    Mail::assertNothingQueued();

    $this->seed(Pl42WalkSeeder::class);
    expect(ClientPerson::query()->withoutGlobalScopes()->count())->toBe(4)
        ->and(WaveClientShare::query()->withoutGlobalScopes()->count())->toBe($shares->count());
});

it('cleans up fully, twice, and when it never ran', function (): void {
    $this->seed(Pl42WalkCleanupSeeder::class);
    $this->seed(Pl42WalkSeeder::class);
    $this->seed(Pl42WalkCleanupSeeder::class);
    $this->seed(Pl42WalkCleanupSeeder::class);

    foreach (['wave_client_shares', 'wave_client_creators', 'wave_client_concepts', 'client_section_views', 'client_notifications', 'client_people', 'brand_portals'] as $table) {
        expect(DB::table($table)->count())->toBe(0, $table);
    }
    expect(DB::table('agencies')->where('slug', 'like', 'pl32-walk%')->count())->toBe(0);
});

it('refuses outside local and testing, and on a database named catalyst', function (): void {
    app()->detectEnvironment(fn () => 'production');
    expect(fn () => (new Pl42WalkSeeder)->run())->toThrow(RuntimeException::class, 'only allowed');
    expect(fn () => (new Pl42WalkCleanupSeeder)->run())->toThrow(RuntimeException::class, 'only allowed');
});

it('refuses the database named catalyst', function (): void {
    DB::connection()->setDatabaseName('catalyst');
    expect(fn () => (new Pl42WalkSeeder)->run())->toThrow(RuntimeException::class, 'catalyst');
    expect(fn () => (new Pl42WalkCleanupSeeder)->run())->toThrow(RuntimeException::class, 'catalyst');
});
