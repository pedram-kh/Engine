<?php

declare(strict_types=1);

use App\Modules\Agencies\Database\Factories\AgencyFactory;
use App\Modules\Brands\Models\Brand;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-4.1 S3: five new tables, schema only. The columns the plan promises are there, the columns it forbids are not, and the
 * unique keys that make "the same address on two brands is two people" true are in the database.
 */

const PORTAL_TABLES = ['portal_sessions', 'brand_portals', 'client_people', 'client_login_codes', 'client_devices'];

/** @return array{0: int, 1: int, 2: int} agency id and two brand ids of it */
function twoBrands(): array
{
    $agency = AgencyFactory::new()->createOne();
    $one = Brand::factory()->createOne(['agency_id' => $agency->id]);
    $two = Brand::factory()->createOne(['agency_id' => $agency->id]);

    return [$agency->id, $one->id, $two->id];
}

it('has the five tables', function (): void {
    foreach (PORTAL_TABLES as $table) {
        expect(Schema::hasTable($table))->toBeTrue($table);
    }
});

it('client_people has no password, token, 2FA or user id, and has the plain columns', function (): void {
    $columns = Schema::getColumnListing('client_people');

    foreach (['password', 'remember_token', 'two_factor_secret', 'user_id', 'type'] as $forbidden) {
        expect($columns)->not->toContain($forbidden);
    }
    foreach (['ulid', 'agency_id', 'brand_id', 'name', 'email', 'email_normalized', 'status', 'preferred_language', 'invited_at', 'activated_at', 'removed_at', 'last_sign_in_at', 'erased_at', 'locked_until', 'added_by_user_id', 'removed_by_user_id'] as $needed) {
        expect($columns)->toContain($needed);
    }
});

it('the codes table stores no code, only a keyed hash', function (): void {
    $columns = Schema::getColumnListing('client_login_codes');

    expect($columns)->toContain('code_hmac');
    expect($columns)->not->toContain('code');
    expect($columns)->not->toContain('token');
    expect($columns)->toContain('attempts')->toContain('expires_at')->toContain('consumed_at')->toContain('voided_at');
});

it('the devices table keeps no IP address and no user agent', function (): void {
    $columns = Schema::getColumnListing('client_devices');

    expect($columns)->not->toContain('ip_address');
    expect($columns)->not->toContain('user_agent');
    expect($columns)->toContain('expires_at')->toContain('revoked_at')->toContain('revoke_reason');
});

it('the same address is allowed on two brands and refused twice on one', function (): void {
    [$agency, $b1, $b2] = twoBrands();
    $row = fn (int $brand, string $email): array => [
        'ulid' => (string) Str::ulid(), 'agency_id' => $agency, 'brand_id' => $brand, 'name' => 'N',
        'email' => $email, 'email_normalized' => strtolower($email), 'status' => 'invited', 'created_at' => now(), 'updated_at' => now(),
    ];

    DB::table('client_people')->insert($row($b1, 'x@example.test'));
    DB::table('client_people')->insert($row($b2, 'x@example.test'));

    expect(fn () => DB::table('client_people')->insert($row($b1, 'x@example.test')))->toThrow(QueryException::class);
});

it('a brand has at most one portal address, and the key is unique', function (): void {
    [$agency, $b1, $b2] = twoBrands();

    DB::table('brand_portals')->insert(['agency_id' => $agency, 'brand_id' => $b1, 'public_key' => 'AAAAAAAAAAAAAAAA']);

    expect(fn () => DB::table('brand_portals')->insert(['agency_id' => $agency, 'brand_id' => $b1, 'public_key' => 'BBBBBBBBBBBBBBBB']))->toThrow(QueryException::class)
        ->and(fn () => DB::table('brand_portals')->insert(['agency_id' => $agency, 'brand_id' => $b2, 'public_key' => 'AAAAAAAAAAAAAAAA']))->toThrow(QueryException::class);
});

it('deleting a person takes their codes and devices with them', function (): void {
    [$agency, $brand] = twoBrands();
    $person = DB::table('client_people')->insertGetId([
        'ulid' => (string) Str::ulid(), 'agency_id' => $agency, 'brand_id' => $brand, 'name' => 'N',
        'email' => 'x@example.test', 'email_normalized' => 'x@example.test', 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('client_login_codes')->insert(['agency_id' => $agency, 'brand_id' => $brand, 'client_person_id' => $person, 'code_hmac' => str_repeat('a', 64), 'expires_at' => now()->addMinutes(10)]);
    DB::table('client_devices')->insert(['ulid' => (string) Str::ulid(), 'agency_id' => $agency, 'brand_id' => $brand, 'client_person_id' => $person, 'expires_at' => now()->addDays(30)]);
    if (DB::getDriverName() === 'sqlite') {
        DB::statement('PRAGMA foreign_keys = ON');
    }

    DB::table('client_people')->where('id', $person)->delete();

    expect(DB::table('client_login_codes')->count())->toBe(0)->and(DB::table('client_devices')->count())->toBe(0);
});

it('the status check refuses an unknown state (PostgreSQL)', function (): void {
    if (DB::getDriverName() !== 'pgsql') {
        $this->markTestSkipped('The CHECK constraint is created on PostgreSQL only.');
    }
    [$agency, $brand] = twoBrands();

    expect(fn () => DB::table('client_people')->insert([
        'ulid' => (string) Str::ulid(), 'agency_id' => $agency, 'brand_id' => $brand, 'name' => 'N',
        'email' => 'x@example.test', 'email_normalized' => 'x@example.test', 'status' => 'bogus', 'created_at' => now(), 'updated_at' => now(),
    ]))->toThrow(QueryException::class);
});
