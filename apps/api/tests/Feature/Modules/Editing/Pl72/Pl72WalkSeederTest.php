<?php

declare(strict_types=1);

use App\Modules\Identity\Models\User;
use Database\Seeders\Pl32WalkSeeder;
use Database\Seeders\Pl63WalkSeeder;
use Database\Seeders\Pl71WalkCleanupSeeder;
use Database\Seeders\Pl71WalkSeeder;
use Database\Seeders\Pl72WalkCleanupSeeder;
use Database\Seeders\Pl72WalkSeeder;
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

/* PL-7.2 Part 3: the walk seeder builds the final-ad states on top of the PL-7.1 world through the product's own calls. */

function pl72wStore(?FakeFootageStorage $set = null): FakeFootageStorage
{
    static $store = null;
    $store = $set ?? $store;

    return $store;
}

function pl72wPutPart(string $url, string $bytes): void
{
    if (preg_match('/partNumber=(\d+)&uploadId=([\w-]+)/', $url, $m) !== 1) {
        throw new RuntimeException('A part link without a part number or an upload id.');
    }
    pl72wStore()->putPart($m[2], (int) $m[1], $bytes);
}

/** @return array<string, array{state: string, versions: list<int>, changed: list<bool>, thumbs: int}> creator e-mail => its one editing job */
function pl72wJobs(): array
{
    $out = [];
    $jobs = DB::table('editing_jobs')
        ->join('handoff_briefs', 'handoff_briefs.id', '=', 'editing_jobs.brief_id')
        ->join('wave_creators', 'wave_creators.id', '=', 'handoff_briefs.wave_creator_id')
        ->join('creators', 'creators.id', '=', 'wave_creators.creator_id')
        ->join('users', 'users.id', '=', 'creators.user_id')
        ->where('editing_jobs.state', '!=', 'on_hold')
        ->get(['editing_jobs.id', 'editing_jobs.state', 'users.email']);
    foreach ($jobs as $job) {
        $ads = DB::table('editing_ads')->where('job_id', $job->id)->whereNull('retired_at')->orderBy('position')->get(['id', 'changed_since_upload']);
        $out[(string) $job->email] = [
            'state' => (string) $job->state,
            'versions' => array_values(array_map(static fn (object $a): int => DB::table('editing_ad_versions')->where('ad_id', $a->id)->whereNull('s3_upload_id')->count(), $ads->all())),
            'changed' => array_values(array_map(static fn (object $a): bool => (bool) $a->changed_since_upload, $ads->all())),
            'thumbs' => DB::table('editing_ad_versions')->whereIn('ad_id', $ads->pluck('id'))->whereNotNull('thumb_object_key')->whereNull('thumb_s3_upload_id')->count(),
        ];
    }

    return $out;
}

beforeEach(function (): void {
    Mail::fake();
    Storage::fake('media');
    pl72wStore(Pl63Fixtures::store());
    $put = static fn (string $url, string $bytes) => pl72wPutPart($url, $bytes);
    Pl63WalkSeeder::$putPart = $put;
    OnboardingScenes::$put = $put;
    Http::fake(static function (Request $request) {
        pl72wPutPart($request->url(), $request->body());

        return Http::response('', 200, ['ETag' => '"'.md5($request->body()).'"']);
    });
});

afterEach(function (): void {
    Pl63WalkSeeder::$putPart = null;
    OnboardingScenes::$put = null;
    Pl72WalkSeeder::$password = null;
});

it('seeds the final-ad states: no upload, 1 of 3 with a changed hook, every ad with two versions on one, and a submitted job', function (): void {
    $this->seed(Pl72WalkSeeder::class);
    $jobs = pl72wJobs();

    expect($jobs['hana'.Pl32WalkSeeder::DOMAIN]['versions'])->toBe([])
        ->and($jobs['dana'.Pl32WalkSeeder::DOMAIN])->toBe(['state' => 'editing', 'versions' => [1, 0, 0], 'changed' => [true, false, false], 'thumbs' => 1])
        ->and($jobs['filip'.Pl32WalkSeeder::DOMAIN])->toBe(['state' => 'editing', 'versions' => [2, 1, 1], 'changed' => [false, false, false], 'thumbs' => 3])
        ->and($jobs['emil'.Pl32WalkSeeder::DOMAIN]['state'])->toBe('in_review')
        ->and($jobs['emil'.Pl32WalkSeeder::DOMAIN]['versions'])->toBe([1, 1, 1]);
    // one file matches the spec and one does not: the reported picture sizes differ (portrait and landscape)
    expect(DB::table('editing_ad_versions')->where('reported_width', 320)->where('reported_height', 180)->count())->toBe(1)
        ->and(DB::table('editing_ad_versions')->where('reported_width', 180)->where('reported_height', 320)->count())->toBe(7);
    // running it again adds nothing
    $this->seed(Pl72WalkSeeder::class);
    expect(DB::table('editing_ad_versions')->count())->toBe(8);
});

/** Hana's card in the walk: its column's stage and the event keys of its moves, oldest first. @return array{stage: string, moves: list<string>} */
function pl72wHanaCard(): array
{
    $card = (array) DB::table('board_cards')->join('board_columns', 'board_columns.id', '=', 'board_cards.column_id')
        ->join('campaign_assignments', 'campaign_assignments.id', '=', 'board_cards.assignment_id')
        ->join('creators', 'creators.id', '=', 'campaign_assignments.creator_id')
        ->where('creators.user_id', User::query()->where('email', 'hana'.Pl32WalkSeeder::DOMAIN)->value('id'))
        ->sole(['board_cards.id', 'board_columns.stage_key']);

    return [
        'stage' => (string) $card['stage_key'],
        'moves' => DB::table('board_card_movements')->where('card_id', $card['id'])->orderBy('id')->pluck('triggered_event_key')->map(static fn ($k): string => (string) $k)->all(),
    ];
}

it('walk fix B2: Pedram’s steps on the walk world — Edna gives back Hana’s job (no ad uploaded): her card returns to Submitted; a new claim moves it to In edits', function (): void {
    $this->seed(Pl72WalkSeeder::class);
    // The walk world reaches In edits by the product's own "editing started" move (not a direct write of the column).
    expect(pl72wHanaCard())->toBe(['stage' => 'in_edits', 'moves' => ['wave_creator.selected', 'wave_creator.brief_sent', 'wave_creator.footage_submitted', 'wave_creator.editing_started']]);

    $agency = (string) DB::table('agencies')->where('slug', Pl32WalkSeeder::AGENCY_A_SLUG)->value('ulid');
    $edna = User::query()->where('email', Pl71WalkSeeder::EDNA)->firstOrFail();
    $hanaJob = (array) DB::table('editing_jobs')->join('handoff_briefs', 'handoff_briefs.id', '=', 'editing_jobs.brief_id')
        ->join('wave_creators', 'wave_creators.id', '=', 'handoff_briefs.wave_creator_id')->join('creators', 'creators.id', '=', 'wave_creators.creator_id')
        ->where('creators.user_id', User::query()->where('email', 'hana'.Pl32WalkSeeder::DOMAIN)->value('id'))
        ->sole(['editing_jobs.ulid', 'editing_jobs.revision', 'editing_jobs.editor_user_id']);
    $hanaUlid = (string) $hanaJob['ulid'];
    expect((int) $hanaJob['editor_user_id'])->toBe($edna->id)
        ->and(DB::table('editing_ad_versions')->join('editing_ads', 'editing_ads.id', '=', 'editing_ad_versions.ad_id')
            ->where('editing_ads.job_id', DB::table('editing_jobs')->where('ulid', $hanaUlid)->value('id'))->count())->toBe(0);

    $this->actingAs($edna)->postJson("/api/v1/agencies/{$agency}/editing/jobs/{$hanaUlid}/unassign", ['revision' => (int) $hanaJob['revision']])->assertOk();
    expect(pl72wHanaCard()['stage'])->toBe('submitted')
        ->and(pl72wHanaCard()['moves'])->toContain('wave_creator.editing_returned');

    $this->actingAs($edna)->postJson("/api/v1/agencies/{$agency}/editing/jobs/{$hanaUlid}/claim")->assertOk();
    expect(pl72wHanaCard()['stage'])->toBe('in_edits');
});

it('sets the typed password, and the password is in no seeder file', function (): void {
    Pl72WalkSeeder::$password = 'typed-by-the-operator-7';
    $this->seed(Pl72WalkSeeder::class);
    expect(Hash::check('typed-by-the-operator-7', User::query()->where('email', Pl71WalkSeeder::ELI)->firstOrFail()->password))->toBeTrue()
        ->and(Pl71WalkSeeder::$password)->toBeNull();
    foreach ([...glob(base_path('database/seeders/Pl72*.php')) ?: [], base_path('app/Console/Commands/SeedWalkPl72.php')] as $file) {
        expect(file_get_contents($file))->not->toContain('typed-by-the-operator');
    }
});

it('the clean-up removes the ads, the versions and their store objects, and the PL-7.1 clean-up still runs after it', function (): void {
    $this->seed(Pl72WalkSeeder::class);
    $before = count(pl72wStore()->objects);
    $files = DB::table('editing_ad_versions')->count() + DB::table('editing_ad_versions')->whereNotNull('thumb_object_key')->count();

    $this->seed(Pl72WalkCleanupSeeder::class);
    expect(DB::table('editing_ad_versions')->count())->toBe(0)
        ->and(DB::table('editing_ads')->count())->toBe(0)
        ->and(count(pl72wStore()->objects))->toBe($before - $files)
        ->and(DB::table('editing_jobs')->count())->toBeGreaterThan(0);
    $this->seed(Pl72WalkCleanupSeeder::class);
    $this->seed(Pl71WalkCleanupSeeder::class);
    expect(DB::table('editing_jobs')->count())->toBe(0);
});

it('the sign-in table lists the editors and the second admin and no password', function (): void {
    $file = sys_get_temp_dir().'/pl72-addresses-'.bin2hex(random_bytes(4)).'.txt';
    $this->artisan('walk:seed-pl72', ['password' => 'typed-by-the-operator-7', '--addresses' => $file])->assertSuccessful();
    $text = (string) file_get_contents($file);
    @unlink($file);
    foreach (Pl71WalkSeeder::PEOPLE as $email) {
        expect($text)->toContain($email);
    }
    expect($text)->toContain(Pl32WalkSeeder::ADMIN_EMAIL)
        ->and(str_contains($text, 'typed-by-the-operator-7'))->toBeFalse();
});

it('walk fix B5: the typed password opens EVERY account, a factory-made one included, and no password is printed', function (): void {
    // An account a factory makes on its own (no e-mail given) carries the factory's built-in password.
    $stray = User::factory()->creator()->create();
    expect(Hash::check('password-12chars', $stray->password))->toBeTrue(); // control: it opens with the built-in one before
    $this->artisan('walk:seed-pl72', ['password' => 'typed-by-the-operator-7'])
        ->doesntExpectOutputToContain('typed-by-the-operator-7')
        ->doesntExpectOutputToContain('password-12chars')
        ->expectsOutputToContain('The password you gave is set on all')
        ->assertSuccessful();
    $users = DB::table('users')->get(['email', 'password']);
    expect($users->count())->toBeGreaterThan(10);
    foreach ($users as $u) {
        expect(Hash::check('typed-by-the-operator-7', (string) $u->password))->toBeTrue("{$u->email} does not open with the typed password");
        expect(Hash::check('password-12chars', (string) $u->password))->toBeFalse("{$u->email} still opens with the built-in password");
    }
});

it('refuses a short password, and the databases named catalyst and catalyst_demo', function (): void {
    $this->artisan('walk:seed-pl72', ['password' => 'short'])->assertFailed();
    expect(DB::table('editing_ads')->count())->toBe(0);
    // control: a long enough password runs
    $this->artisan('walk:seed-pl72', ['password' => 'long-enough-password'])->assertSuccessful();
    expect(DB::table('editing_ads')->count())->toBeGreaterThan(0);
    $source = (string) file_get_contents(base_path('database/seeders/Pl72WalkSeeder.php')).(string) file_get_contents(base_path('database/seeders/Pl72WalkCleanupSeeder.php')).(string) file_get_contents(base_path('app/Console/Commands/SeedWalkPl72.php'));
    expect(substr_count($source, "['catalyst', 'catalyst_demo']"))->toBe(3);
});
