<?php

declare(strict_types=1);

use App\Modules\Agencies\Enums\AgencyRole;
use App\Modules\Identity\Models\User;
use Database\Seeders\Pl32WalkSeeder;
use Database\Seeders\Pl63WalkSeeder;
use Database\Seeders\Pl6x2WalkCleanupSeeder;
use Database\Seeders\Pl71WalkCleanupSeeder;
use Database\Seeders\Pl71WalkSeeder;
use Database\Seeders\Support\OnboardingScenes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeFootageStorage;
use Tests\Support\Pl63Fixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/* PL-7.1 Part 3: the walk seeder builds the editing world through the product's own calls; the password is only the argument. */

function pl71Store(?FakeFootageStorage $set = null): FakeFootageStorage
{
    static $store = null;
    $store = $set ?? $store;

    return $store;
}

function pl71PutPart(string $url, string $bytes): void
{
    if (preg_match('/partNumber=(\d+)&uploadId=([\w-]+)/', $url, $m) !== 1) {
        throw new RuntimeException('A part link without a part number or an upload id.');
    }
    pl71Store()->putPart($m[2], (int) $m[1], $bytes);
}

/** @return array<string, list<array{state: string, editor: ?string}>> creator e-mail => its jobs */
function pl71Jobs(): array
{
    $out = [];
    $rows = DB::table('editing_jobs')
        ->join('handoff_briefs', 'handoff_briefs.id', '=', 'editing_jobs.brief_id')
        ->join('wave_creators', 'wave_creators.id', '=', 'handoff_briefs.wave_creator_id')
        ->join('creators', 'creators.id', '=', 'wave_creators.creator_id')
        ->join('users', 'users.id', '=', 'creators.user_id')
        ->leftJoin('users as editors', 'editors.id', '=', 'editing_jobs.editor_user_id')
        ->orderBy('editing_jobs.id')
        ->get(['users.email', 'editing_jobs.state', 'editors.email as editor']);
    foreach ($rows as $r) {
        $out[(string) $r->email][] = ['state' => (string) $r->state, 'editor' => $r->editor === null ? null : (string) $r->editor];
    }

    return $out;
}

beforeEach(function (): void {
    Mail::fake();
    Storage::fake('media');
    pl71Store(Pl63Fixtures::store());
    $put = static fn (string $url, string $bytes) => pl71PutPart($url, $bytes);
    Pl63WalkSeeder::$putPart = $put;
    OnboardingScenes::$put = $put;
    Http::fake(static function (Request $request) {
        pl71PutPart($request->url(), $request->body());

        return Http::response('', 200);
    });
});

afterEach(function (): void {
    Pl63WalkSeeder::$putPart = null;
    OnboardingScenes::$put = null;
    Pl71WalkSeeder::$password = null;
});

it('seeds the editing world: one job in the pool, one assigned, one started with the script changed, Nora on hold, the spec and a kit of two', function (): void {
    $this->seed(Pl71WalkSeeder::class);
    $jobs = pl71Jobs();

    expect($jobs['filip'.Pl32WalkSeeder::DOMAIN])->toBe([['state' => 'ready', 'editor' => null]])
        ->and($jobs['hana'.Pl32WalkSeeder::DOMAIN])->toBe([['state' => 'editing', 'editor' => Pl71WalkSeeder::EDNA]])
        ->and($jobs['dana'.Pl32WalkSeeder::DOMAIN])->toBe([['state' => 'editing', 'editor' => Pl71WalkSeeder::ELI]])
        ->and($jobs['nora'.Pl32WalkSeeder::DOMAIN])->toBe([['state' => 'on_hold', 'editor' => null], ['state' => 'on_hold', 'editor' => null]])
        ->and(DB::table('wave_editing_settings')->count())->toBe(1)
        ->and(DB::table('brand_editing_kit_files')->whereNull('s3_upload_id')->count())->toBe(2);
    // agency B has exactly one admin (the walk's "the last admin cannot be removed"); agency A has more than one (control)
    $admins = fn (string $slug): int => DB::table('agency_users')->join('agencies', 'agencies.id', '=', 'agency_users.agency_id')
        ->where('agencies.slug', $slug)->where('agency_users.role', AgencyRole::AgencyAdmin->value)->whereNull('agency_users.deleted_at')->count();
    expect($admins('pl32-walk-agency-b'))->toBe(1)
        ->and($admins('pl32-walk-agency-a'))->toBe(2);
    // the second admin of agency A (ruling 2026-12-08): Ava, on a reserved example domain, an admin
    expect(Pl71WalkSeeder::AVA)->toEndWith('.example.test')
        ->and(DB::table('agency_users')->join('users', 'users.id', '=', 'agency_users.user_id')->where('users.email', Pl71WalkSeeder::AVA)->value('agency_users.role'))->toBe(AgencyRole::AgencyAdmin->value);
    // the three editors are on reserved example domains
    foreach (Pl71WalkSeeder::EDITORS as $email) {
        expect($email)->toEndWith('.example.test')
            ->and(DB::table('agency_users')->join('users', 'users.id', '=', 'agency_users.user_id')->where('users.email', $email)->value('agency_users.role'))->toBe(AgencyRole::AgencyEditor->value);
    }
});

it('sets the typed password on the editors too, and the password is in no seeder file', function (): void {
    Pl71WalkSeeder::$password = 'typed-by-the-operator-7';
    $this->seed(Pl71WalkSeeder::class);
    expect(Hash::check('typed-by-the-operator-7', User::query()->where('email', Pl71WalkSeeder::EDNA)->firstOrFail()->password))->toBeTrue()
        ->and(Hash::check('typed-by-the-operator-7', User::query()->where('email', Pl71WalkSeeder::AVA)->firstOrFail()->password))->toBeTrue()
        ->and(Hash::check('typed-by-the-operator-7', User::query()->where('email', Pl32WalkSeeder::ADMIN_EMAIL)->firstOrFail()->password))->toBeTrue();
    foreach ([...glob(base_path('database/seeders/Pl71*.php')) ?: [], base_path('app/Console/Commands/SeedWalkPl71.php')] as $file) {
        expect(file_get_contents($file))->not->toContain('typed-by-the-operator');
    }
});

it('the clean-up removes the editing rows, the kit objects and the editors, and the PL-6X.2 clean-up still runs after it', function (): void {
    $this->seed(Pl71WalkSeeder::class);
    $before = count(pl71Store()->objects);

    $this->seed(Pl71WalkCleanupSeeder::class);
    foreach (['editing_jobs', 'editing_job_messages', 'wave_editing_settings', 'brand_editing_kit_files'] as $table) {
        expect(DB::table($table)->count())->toBe(0);
    }
    expect(DB::table('users')->whereIn('email', Pl71WalkSeeder::PEOPLE)->count())->toBe(0)
        ->and(count(pl71Store()->objects))->toBe($before - 2)
        ->and(DB::table('users')->where('email', Pl32WalkSeeder::ADMIN_EMAIL)->exists())->toBeTrue();
    $this->seed(Pl71WalkCleanupSeeder::class);
    $this->seed(Pl6x2WalkCleanupSeeder::class);
});

it('the sign-in table lists the three editors and no password', function (): void {
    $file = sys_get_temp_dir().'/pl71-addresses-'.bin2hex(random_bytes(4)).'.txt';
    $this->artisan('walk:seed-pl71', ['password' => 'typed-by-the-operator-7', '--addresses' => $file])->assertSuccessful();
    $text = (string) file_get_contents($file);
    @unlink($file);
    foreach (Pl71WalkSeeder::PEOPLE as $email) {
        expect($text)->toContain($email);
    }
    expect($text)->toContain(Pl32WalkSeeder::ADMIN_EMAIL)
        ->and(str_contains($text, 'typed-by-the-operator-7'))->toBeFalse();
});

it('refuses a short password, and the databases named catalyst and catalyst_demo', function (): void {
    $this->artisan('walk:seed-pl71', ['password' => 'short'])->assertFailed();
    expect(DB::table('editing_jobs')->count())->toBe(0);
    $source = (string) file_get_contents(base_path('database/seeders/Pl71WalkSeeder.php')).(string) file_get_contents(base_path('database/seeders/Pl71WalkCleanupSeeder.php')).(string) file_get_contents(base_path('app/Console/Commands/SeedWalkPl71.php'));
    expect(substr_count($source, "['catalyst', 'catalyst_demo']"))->toBe(3);
});
