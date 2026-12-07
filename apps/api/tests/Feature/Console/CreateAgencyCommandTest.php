<?php

declare(strict_types=1);

use App\Modules\Agencies\Enums\AgencyRole;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Agencies\Models\AgencyMembership;
use App\Modules\Identity\Enums\UserType;
use App\Modules\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

uses(TestCase::class);
uses(RefreshDatabase::class);

it('creates one agency with the production defaults and prints the next step', function (): void {
    $this->artisan('agency:create', [
        'name' => 'Example Agency',
        '--slug' => 'example-agency',
        '--country' => 'PT',
    ])
        ->expectsOutputToContain('Agency created: Example Agency (example-agency)')
        ->expectsOutputToContain('php artisan admin:create <email> --agency=example-agency')
        ->assertSuccessful();

    expect(Agency::query()->count())->toBe(1);

    $agency = Agency::query()->where('slug', 'example-agency')->firstOrFail();

    expect($agency->name)->toBe('Example Agency')
        ->and($agency->country_code)->toBe('PT')
        ->and($agency->default_currency)->toBe('EUR')
        ->and($agency->default_language)->toBe('en')
        ->and($agency->subscription_tier)->toBe('pilot')
        ->and($agency->subscription_status)->toBe('active')
        ->and($agency->is_active)->toBeTrue()
        ->and($agency->suspended_at)->toBeNull()
        ->and($agency->settings)->toBe([
            'blacklist_notification_default' => false,
            'escrow_funding_moment' => 'on_contract_sign',
        ]);
});

it('accepts an explicit currency and language', function (): void {
    $this->artisan('agency:create', [
        'name' => 'Beispiel Agentur',
        '--slug' => 'beispiel',
        '--country' => 'DE',
        '--currency' => 'USD',
        '--language' => 'de',
    ])->assertSuccessful();

    $agency = Agency::query()->where('slug', 'beispiel')->firstOrFail();

    expect($agency->country_code)->toBe('DE')
        ->and($agency->default_currency)->toBe('USD')
        ->and($agency->default_language)->toBe('de');
});

it('refuses a duplicate slug and changes nothing', function (): void {
    Agency::factory()->createOne(['slug' => 'taken', 'name' => 'First']);

    $this->artisan('agency:create', [
        'name' => 'Second',
        '--slug' => 'taken',
        '--country' => 'PT',
    ])
        ->expectsOutputToContain('already exists')
        ->assertFailed();

    expect(Agency::query()->count())->toBe(1)
        ->and(Agency::query()->where('slug', 'taken')->firstOrFail()->name)->toBe('First');
});

it('refuses a soft-deleted slug and changes nothing', function (): void {
    $gone = Agency::factory()->createOne(['slug' => 'gone', 'name' => 'Gone']);
    $gone->delete();

    $this->artisan('agency:create', [
        'name' => 'Again',
        '--slug' => 'gone',
        '--country' => 'PT',
    ])
        ->expectsOutputToContain('possibly soft-deleted')
        ->assertFailed();

    expect(Agency::query()->withTrashed()->count())->toBe(1)
        ->and(Agency::query()->count())->toBe(0);
});

it('refuses a bad slug', function (string $slug): void {
    $this->artisan('agency:create', [
        'name' => 'Bad Slug',
        '--slug' => $slug,
        '--country' => 'PT',
    ])
        ->expectsOutputToContain('--slug is required')
        ->assertFailed();

    expect(Agency::query()->count())->toBe(0);
})->with([
    'upper case' => 'Example',
    'space' => 'my agency',
    'underscore' => 'my_agency',
    'leading hyphen' => '-agency',
    'trailing hyphen' => 'agency-',
    'double hyphen' => 'my--agency',
    'accent' => 'agência',
    'too long' => str_repeat('a', 65),
    'empty' => '',
]);

it('refuses a bad country', function (string $country): void {
    $this->artisan('agency:create', [
        'name' => 'Bad Country',
        '--slug' => 'bad-country',
        '--country' => $country,
    ])
        ->expectsOutputToContain('--country is required')
        ->assertFailed();

    expect(Agency::query()->count())->toBe(0);
})->with([
    'name instead of code' => 'Portugal',
    'one letter' => 'P',
    'three letters' => 'PRT',
    'lower case' => 'pt',
    'digits' => '12',
    'empty' => '',
]);

it('refuses a bad currency and a bad language', function (): void {
    $this->artisan('agency:create', [
        'name' => 'Bad Currency',
        '--slug' => 'bad-currency',
        '--country' => 'PT',
        '--currency' => 'euro',
    ])->assertFailed();

    $this->artisan('agency:create', [
        'name' => 'Bad Language',
        '--slug' => 'bad-language',
        '--country' => 'PT',
        '--language' => 'zz',
    ])->assertFailed();

    expect(Agency::query()->count())->toBe(0);
});

it('refuses a missing slug and a missing country', function (): void {
    $this->artisan('agency:create', ['name' => 'No Slug', '--country' => 'PT'])
        ->expectsOutputToContain('--slug is required')
        ->assertFailed();

    $this->artisan('agency:create', ['name' => 'No Country', '--slug' => 'no-country'])
        ->expectsOutputToContain('--country is required')
        ->assertFailed();

    expect(Agency::query()->count())->toBe(0);
});

it('refuses a blank name', function (): void {
    $this->artisan('agency:create', [
        'name' => '   ',
        '--slug' => 'blank-name',
        '--country' => 'PT',
    ])->assertFailed();

    expect(Agency::query()->count())->toBe(0);
});

it('creates no user, no membership and sends no mail or notification', function (): void {
    Mail::fake();
    Notification::fake();

    $this->artisan('agency:create', [
        'name' => 'Quiet Agency',
        '--slug' => 'quiet',
        '--country' => 'PT',
    ])->assertSuccessful();

    expect(User::query()->count())->toBe(0)
        ->and(AgencyMembership::query()->count())->toBe(0);

    Mail::assertNothingSent();
    Mail::assertNothingQueued();
    Notification::assertNothingSent();
});

it('is followed by admin:create --agency=<slug>, which then succeeds on it', function (): void {
    $this->artisan('agency:create', [
        'name' => 'Bootstrap Agency',
        '--slug' => 'bootstrap',
        '--country' => 'PT',
    ])->assertSuccessful();

    $this->artisan('admin:create', [
        'email' => 'first@example.com',
        '--first-name' => 'First',
        '--last-name' => 'Admin',
        '--agency' => 'bootstrap',
    ])
        ->expectsOutputToContain('Agency member created: first@example.com (agency_admin @ bootstrap)')
        ->assertSuccessful();

    $agency = Agency::query()->where('slug', 'bootstrap')->firstOrFail();
    $user = User::query()->where('email', 'first@example.com')->firstOrFail();
    $membership = AgencyMembership::query()
        ->where('agency_id', $agency->id)
        ->where('user_id', $user->id)
        ->firstOrFail();

    expect($user->type)->toBe(UserType::AgencyUser)
        ->and($membership->role)->toBe(AgencyRole::AgencyAdmin);
});
