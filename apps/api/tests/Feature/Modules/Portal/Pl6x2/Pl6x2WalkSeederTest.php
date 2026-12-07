<?php

declare(strict_types=1);

use App\Modules\Identity\Models\User;
use Database\Seeders\Pl32WalkSeeder;
use Database\Seeders\Pl42WalkSeeder;
use Database\Seeders\Pl63WalkSeeder;
use Database\Seeders\Pl6x1WalkCleanupSeeder;
use Database\Seeders\Pl6x2WalkCleanupSeeder;
use Database\Seeders\Pl6x2WalkSeeder;
use Database\Seeders\Support\OnboardingScenes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Laravel\Pennant\Feature;
use Tests\Support\FakeFootageStorage;
use Tests\Support\Pl63Fixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/* PL-6X.2: the walk seeder builds Team, Files, requests and the kick-off link through the product's own calls; the password is only the argument. */

function pl6x2Store(?FakeFootageStorage $set = null): FakeFootageStorage
{
    static $store = null;
    $store = $set ?? $store;

    return $store;
}

beforeEach(function (): void {
    Mail::fake();
    Storage::fake('media');
    pl6x2Store(Pl63Fixtures::store());
    $put = function (string $url, string $bytes): void {
        if (preg_match('/partNumber=(\d+)&uploadId=([\w-]+)/', $url, $m) !== 1) {
            throw new RuntimeException('A part link without a part number or an upload id.');
        }
        pl6x2Store()->putPart($m[2], (int) $m[1], $bytes);
    };
    Pl63WalkSeeder::$putPart = $put;
    OnboardingScenes::$put = $put;
});

afterEach(function (): void {
    Pl63WalkSeeder::$putPart = null;
    OnboardingScenes::$put = null;
    Pl6x2WalkSeeder::$password = null;
});

it('seeds two people on Bolt Snacks (one added by the other), nobody on Quiet Brand, two files and two requests and a kick-off link on Bolt Food only; keeps the PL-6X.1 world', function (): void {
    $this->seed(Pl6x2WalkSeeder::class);

    $brand = fn (string $n): int => (int) DB::table('brands')->where('name', $n)->value('id');
    $people = fn (string $n): int => DB::table('client_people')->where('brand_id', $brand($n))->count();
    expect($people('Bolt Snacks'))->toBe(2)->and($people('Quiet Brand'))->toBe(0)->and(DB::table('client_person_inviters')->count())->toBe(1);
    $addedId = DB::table('client_person_inviters')->value('client_person_id');
    $inviterId = DB::table('client_person_inviters')->value('invited_by_client_person_id');
    expect(DB::table('client_people')->where('id', $addedId)->value('brand_id'))->toBe($brand('Bolt Snacks'))
        ->and(DB::table('client_people')->where('id', $inviterId)->value('email_normalized'))->toBe(Pl42WalkSeeder::DORA);
    expect(DB::table('brand_portals')->where('brand_id', $brand('Quiet Brand'))->exists())->toBeTrue();

    expect(DB::table('brand_client_files')->where('brand_id', $brand('Bolt Food'))->count())->toBe(2)
        ->and(DB::table('brand_client_files')->where('brand_id', $brand('Bolt Snacks'))->count())->toBe(0);
    expect(DB::table('file_requests')->where('status', 'open')->count())->toBe(1)->and(DB::table('file_requests')->where('status', 'fulfilled')->count())->toBe(1);
    expect(DB::table('brand_client_settings')->where('brand_id', $brand('Bolt Food'))->value('booking_url'))->toBe(Pl6x2WalkSeeder::KICKOFF)
        ->and(DB::table('brand_client_settings')->where('brand_id', $brand('Bolt Snacks'))->value('booking_url'))->toBeNull();
    // The PL-6X.1 world is still there: half answered, submitted, Emil's two voice takes, Hana in editing.
    expect(DB::table('brand_questionnaires')->count())->toBe(2)->and(DB::table('brand_questionnaires')->whereNotNull('submitted_at')->count())->toBe(1);
    expect(DB::table('footage_clips')->where('container', 'wav')->where('status', 'uploaded')->count())->toBe(3);
    // Running it again changes nothing.
    $this->seed(Pl6x2WalkSeeder::class);
    expect(DB::table('file_requests')->count())->toBe(2)->and(DB::table('client_person_inviters')->count())->toBe(1);
});

it('B3: it seeds with the walk flags ALREADY on (it switches them off to seed, and leaves them on)', function (): void {
    // The flags live in the database store here (the array store used by the other tests forgets a value when the cache is flushed).
    config(['pennant.default' => 'database']);
    Feature::purge();
    foreach (Pl6x2WalkSeeder::FLAGS as $flag) {
        Feature::activate($flag);
    }
    $this->seed(Pl6x2WalkSeeder::class);

    expect(DB::table('file_requests')->count())->toBe(2)->and(DB::table('brand_questionnaires')->count())->toBe(2);
    Feature::flushCache();
    foreach (Pl6x2WalkSeeder::FLAGS as $flag) {
        expect(Feature::active($flag))->toBeTrue($flag);
    }
});

it('sets the typed password on the walk accounts and nothing else; with none given the walk password stays', function (): void {
    $this->seed(Pl6x2WalkSeeder::class);
    $admin = User::query()->where('email', Pl32WalkSeeder::ADMIN_EMAIL)->firstOrFail();
    expect(Hash::check(Pl32WalkSeeder::PASSWORD, $admin->password))->toBeTrue();

    Pl6x2WalkSeeder::$password = 'typed-by-the-operator-1';
    $this->seed(Pl6x2WalkSeeder::class);
    expect(Hash::check('typed-by-the-operator-1', User::query()->where('email', Pl32WalkSeeder::ADMIN_EMAIL)->firstOrFail()->password))->toBeTrue()
        ->and(Hash::check('typed-by-the-operator-1', User::query()->where('email', 'emil'.Pl32WalkSeeder::DOMAIN)->firstOrFail()->password))->toBeTrue();
    foreach (glob(base_path('database/seeders/Pl6x2*.php')) ?: [] as $file) {
        expect(file_get_contents($file))->not->toContain('typed-by-the-operator');
    }
});

it('the clean-up removes every row and object of this chunk and leaves the PL-6X.1 world for its own clean-up', function (): void {
    $this->seed(Pl6x2WalkSeeder::class);
    expect(pl6x2Store()->objects)->not->toBeEmpty();
    $objectsBefore = count(pl6x2Store()->objects);

    $this->seed(Pl6x2WalkCleanupSeeder::class);
    foreach (['file_requests', 'brand_client_files', 'client_person_inviters', 'client_file_uploads'] as $table) {
        expect(DB::table($table)->count())->toBe(0);
    }
    expect(DB::table('brands')->where('name', 'Quiet Brand')->exists())->toBeFalse()
        ->and(DB::table('client_people')->where('email_normalized', Pl6x2WalkSeeder::COLLEAGUE)->exists())->toBeFalse()
        ->and(count(pl6x2Store()->objects))->toBe($objectsBefore - 2)
        ->and(DB::table('brand_questionnaires')->count())->toBe(2);
    // Twice is fine, and the PL-6X.1 clean-up still runs after it.
    $this->seed(Pl6x2WalkCleanupSeeder::class);
    $this->seed(Pl6x1WalkCleanupSeeder::class);
    expect(DB::table('brand_questionnaires')->count())->toBe(0);
});

it('B4: the sign-in table names EVERY person (agency, platform, creators, clients) with the portal link of each client brand, and no password', function (): void {
    $file = sys_get_temp_dir().'/pl6x2-addresses-'.bin2hex(random_bytes(4)).'.txt';
    $password = 'typed-by-the-operator-1';
    $this->artisan('walk:seed-pl6x2', ['password' => $password, '--addresses' => $file])->assertSuccessful();
    $text = (string) file_get_contents($file);
    @unlink($file);

    // every user of the walk domains and every client person is in the file, by e-mail address
    $emails = DB::table('users')->where(fn ($q) => $q->where('email', 'like', '%@pl32-walk.local')->orWhere('email', 'like', '%@pl32-walk-b.local'))->pluck('email')
        ->merge(DB::table('client_people')->pluck('email'));
    expect($emails->count())->toBeGreaterThan(15);
    foreach ($emails as $email) {
        expect($text)->toContain((string) $email);
    }
    // Ines, with the portal link of HER brand (the other agency's)
    $key = (string) DB::table('brand_portals')->where('brand_id', (int) DB::table('client_people')->where('email_normalized', Pl42WalkSeeder::INES)->value('brand_id'))->value('public_key');
    $ines = collect(explode("\n", $text))->first(fn (string $l): bool => str_contains($l, Pl42WalkSeeder::INES));
    expect($ines)->toContain('Ines Client')->and($ines)->toContain('/b/'.$key);
    // the brand nobody is invited to has its link too; the password is nowhere
    expect($text)->toContain('Quiet Brand')->and($text)->toContain('DATABASE: ');
    expect(str_contains($text, $password))->toBeFalse()->and(str_contains($text, Pl32WalkSeeder::PASSWORD))->toBeFalse();
});

it('refuses the databases named catalyst and catalyst_demo', function (): void {
    $source = (string) file_get_contents(base_path('database/seeders/Pl6x2WalkSeeder.php')).(string) file_get_contents(base_path('database/seeders/Pl6x2WalkCleanupSeeder.php')).(string) file_get_contents(base_path('app/Console/Commands/SeedWalkPl6x2.php'));
    expect(substr_count($source, "['catalyst', 'catalyst_demo']"))->toBe(3);
});
