<?php

declare(strict_types=1);

use App\Modules\Portal\Features\PortalEnabled;
use App\Modules\Portal\Models\ClientPerson;
use Database\Seeders\Pl41WalkCleanupSeeder;
use Database\Seeders\Pl41WalkSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Laravel\Pennant\Feature;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('seeds three people in the three states, the same address on two brands, a second brand of the same agency, made-up addresses only, flag off, nothing sent; idempotent', function (): void {
    Mail::fake();
    $this->seed(Pl41WalkSeeder::class);

    $people = ClientPerson::query()->withoutGlobalScopes()->get();
    expect($people)->toHaveCount(5)
        ->and($people->pluck('email_normalized')->every(fn ($e) => str_ends_with($e, '@client.example.test')))->toBeTrue()
        ->and($people->where('email_normalized', Pl41WalkSeeder::INES)->pluck('brand_id')->unique())->toHaveCount(2)
        ->and($people->where('brand_id', $people->firstOrFail()->brand_id)->pluck('status')->sort()->values()->all())->toContain('invited', 'active', 'removed')
        ->and(DB::table('brand_portals')->count())->toBe(3)
        ->and(Feature::active(PortalEnabled::NAME))->toBeFalse();
    Mail::assertNothingQueued();
    Mail::assertNothingSent();

    $this->seed(Pl41WalkSeeder::class);
    expect(ClientPerson::query()->withoutGlobalScopes()->count())->toBe(5);
});

it('cleans up fully, twice, and when it never ran', function (): void {
    $this->seed(Pl41WalkCleanupSeeder::class);
    $this->seed(Pl41WalkSeeder::class);
    $this->seed(Pl41WalkCleanupSeeder::class);
    $this->seed(Pl41WalkCleanupSeeder::class);

    expect(DB::table('client_people')->count())->toBe(0)->and(DB::table('brand_portals')->count())->toBe(0)->and(DB::table('agencies')->where('slug', 'like', 'pl32-walk%')->count())->toBe(0);
});

it('refuses outside local and testing, and on a database named catalyst', function (): void {
    app()->detectEnvironment(fn () => 'production');
    expect(fn () => (new Pl41WalkSeeder)->run())->toThrow(RuntimeException::class, 'only allowed');
    expect(fn () => (new Pl41WalkCleanupSeeder)->run())->toThrow(RuntimeException::class, 'only allowed');
});

it('refuses the database named catalyst', function (): void {
    DB::connection()->setDatabaseName('catalyst');
    expect(fn () => (new Pl41WalkSeeder)->run())->toThrow(RuntimeException::class, 'catalyst');
    expect(fn () => (new Pl41WalkCleanupSeeder)->run())->toThrow(RuntimeException::class, 'catalyst');
});
