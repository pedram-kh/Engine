<?php

declare(strict_types=1);

use Database\Seeders\Support\OnboardingScenes;
use Faker\Generator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Pennant\Feature;
use Tests\Support\FakeFootageStorage;
use Tests\Support\Pick;
use Tests\Support\Pl63Fixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-6X.1 ruling 13: the staging seed. The database in every run is the one the test harness gives; the storage is in memory; the mailer is
 * the fake one. The mailbox pattern and the password are made up here at run time; none is written anywhere.
 */

function stagingStore(?FakeFootageStorage $set = null): FakeFootageStorage
{
    static $store = null;
    $store = $set ?? $store;

    return $store;
}

/** @return array<string, int> row count of every table */
function stagingCounts(): array
{
    $out = [];
    foreach (Schema::getTables() as $t) {
        if (! in_array($t['name'], ['migrations', 'sqlite_sequence'], true)) {
            $out[$t['name']] = DB::table($t['name'])->count();
        }
    }

    return $out;
}

beforeEach(function (): void {
    // PL-6X.1 Stage 2 (0.1): the staging server has no development packages, so no Faker. Every run in this file makes the generator throw:
    // a factory, `fake()` or anything else that asks for Faker fails the test (proof that the command does not need it).
    app()->bind(Generator::class, static function (): never {
        throw new LogicException('Faker was asked for: the staging seed must not need it.');
    });
    Mail::fake();
    Storage::fake('media');
    stagingStore(Pl63Fixtures::store());
    OnboardingScenes::$put = function (string $url, string $bytes): void {
        if (preg_match('/partNumber=(\d+)&uploadId=([\w-]+)/', $url, $m) !== 1) {
            throw new RuntimeException('A part link without a part number or an upload id.');
        }
        stagingStore()->putPart($m[2], (int) $m[1], $bytes);
    };
});

afterEach(function (): void {
    OnboardingScenes::$put = null;
});

it('the staging commands and their row maker name no factory, no Faker and no fake() call (a server built without development packages)', function (): void {
    foreach (['app/Console/Commands/SeedStagingOnboarding.php', 'app/Console/Commands/CleanStagingOnboarding.php', 'app/Console/Commands/StagingGuard.php', 'database/seeders/Support/StagingOnboardingSeed.php', 'database/seeders/Support/StagingRows.php', 'database/seeders/Support/OnboardingScenes.php'] as $file) {
        $src = (string) file_get_contents(base_path($file));
        expect($src)->not->toContain('::factory(')->and($src)->not->toContain('Factory::new')->and($src)->not->toContain('Faker\\')->and($src)->not->toMatch('/\bfake\(/');
    }
});

const STAGING_PATTERN = 'qa+{slug}@mailbox.example.test';

it('refuses production, and refuses local unless forced, and writes nothing either time', function (): void {
    $before = stagingCounts();
    $original = app()->environment();
    $password = Str::random(24);
    foreach (['production' => [], 'local' => []] as $env => $extra) {
        app()->detectEnvironment(fn (): string => $env);
        try {
            $this->artisan('staging:seed-onboarding', ['--mailbox' => STAGING_PATTERN, '--password' => $password, '--switch-flags-on' => true])->assertFailed();
            $this->artisan('staging:clean-onboarding', ['--yes' => true])->assertFailed();
        } finally {
            app()->detectEnvironment(fn (): string => $original);
        }
    }
    expect(stagingCounts())->toBe($before);
});

it('has no default mailbox and no default password, and checks the pattern', function (): void {
    $before = stagingCounts();
    $password = Str::random(24);
    // Not interactive in a test run: nothing is asked, so a missing value is a refusal.
    $this->artisan('staging:seed-onboarding', ['--password' => $password, '--switch-flags-on' => true, '--no-interaction' => true])->assertFailed();
    $this->artisan('staging:seed-onboarding', ['--mailbox' => STAGING_PATTERN, '--switch-flags-on' => true, '--no-interaction' => true])->assertFailed();
    $this->artisan('staging:seed-onboarding', ['--mailbox' => STAGING_PATTERN, '--password' => 'short', '--switch-flags-on' => true, '--no-interaction' => true])->assertFailed();
    foreach (['nobody@mailbox.example.test', 'qa+{slug}+{slug}@mailbox.example.test', 'not an address {slug}', '{slug}'] as $bad) {
        $this->artisan('staging:seed-onboarding', ['--mailbox' => $bad, '--password' => $password, '--switch-flags-on' => true, '--no-interaction' => true])->assertFailed();
    }
    expect(stagingCounts())->toBe($before);

    $source = (string) file_get_contents(app_path('Console/Commands/SeedStagingOnboarding.php')).(string) file_get_contents(database_path('seeders/Support/StagingOnboardingSeed.php'));
    expect($source)->not->toMatch('/[a-z0-9._+-]+@[a-z0-9-]+\.[a-z.]{2,}/i')->and($source)->not->toContain("'password' => '")->and($source)->not->toContain('password-12chars');
});

it('refuses when a flag it needs is off and the person did not say to switch it on', function (): void {
    Feature::flushCache();
    Feature::deactivate('portal_enabled');
    $before = stagingCounts();
    $this->artisan('staging:seed-onboarding', ['--mailbox' => STAGING_PATTERN, '--password' => Str::random(24), '--no-interaction' => true])->assertFailed();
    expect(stagingCounts())->toBe($before);
});

it('builds every state with the operator mailbox pattern and password for every person, then the clean-up removes all of it', function (): void {
    $before = stagingCounts();
    $password = Str::random(24);
    $this->artisan('staging:seed-onboarding', ['--mailbox' => STAGING_PATTERN, '--password' => $password, '--switch-flags-on' => true, '--no-interaction' => true])
        ->assertSuccessful()->doesntExpectOutputToContain($password);

    // Every person it made uses the pattern, and only the pattern.
    $users = DB::table('users')->pluck('email')->all();
    $clients = DB::table('client_people')->pluck('email')->all();
    expect($users)->not->toBeEmpty()->and($clients)->toHaveCount(9);
    foreach (array_merge($users, $clients) as $address) {
        expect($address)->toMatch('/^qa\+[a-z0-9-]+@mailbox\.example\.test$/');
    }
    foreach (DB::table('users')->get() as $u) {
        expect(Hash::check($password, (string) $u->password))->toBeTrue();
    }
    // Nothing in the questionnaire answers is an address outside the pattern.
    expect(json_encode(DB::table('brand_questionnaire_answers')->pluck('value')->all()))->not->toContain('example.test/');

    // The states.
    $q = fn (string $brand): ?array => Pick::cols(DB::table('brand_questionnaires')->join('brands', 'brands.id', '=', 'brand_questionnaires.brand_id')->where('brands.name', $brand)->first(['brand_questionnaires.id', 'brand_questionnaires.submitted_at']));
    expect($q('Questionnaire Unsent'))->toBeNull()->and($q('Questionnaire Half'))->not->toBeNull()->and($q('Questionnaire Submitted'))->not->toBeNull()
        ->and(($q('Questionnaire Half')['submitted_at'] ?? null))->toBeNull()->and(($q('Questionnaire Submitted')['submitted_at'] ?? null))->not->toBeNull();
    $brief = fn (string $local): ?array => Pick::cols(DB::table('handoff_briefs')->join('creators', 'creators.id', '=', 'handoff_briefs.creator_id')->join('users', 'users.id', '=', 'creators.user_id')->where('users.email', str_replace('{slug}', $local, STAGING_PATTERN))->first(['handoff_briefs.acknowledged_at', 'handoff_briefs.declined_at', 'handoff_briefs.id']));
    $footage = fn (string $local) => DB::table('footage_submissions')->join('creators', 'creators.id', '=', 'footage_submissions.creator_id')->join('users', 'users.id', '=', 'creators.user_id')->where('users.email', str_replace('{slug}', $local, STAGING_PATTERN))->value('footage_submissions.state');
    expect($brief('creator-not-sent'))->toBeNull()->and($brief('creator-unread'))->not->toBeNull()->and($brief('creator-declined'))->not->toBeNull()
        ->and(($brief('creator-unread')['acknowledged_at'] ?? null))->toBeNull()->and(($brief('creator-declined')['declined_at'] ?? null))->not->toBeNull()
        ->and($footage('creator-half'))->toBe('in_progress')->and($footage('creator-submitted'))->toBe('submitted')->and($footage('creator-refilm'))->toBe('refilm_asked')->and($footage('creator-approved'))->toBe('approved')
        ->and($footage('creator-update'))->toBe('submitted');
    $extras = fn (string $local) => DB::table('footage_extras')->join('footage_submissions', 'footage_submissions.id', '=', 'footage_extras.submission_id')->join('creators', 'creators.id', '=', 'footage_submissions.creator_id')->join('users', 'users.id', '=', 'creators.user_id')->where('users.email', str_replace('{slug}', $local, STAGING_PATTERN))->where('footage_extras.status', 'ready')->count();
    expect($extras('creator-extras'))->toBe(4)->and($extras('creator-extras-30'))->toBe(30)
        ->and(DB::table('footage_clips')->where('container', 'wav')->where('status', 'uploaded')->count())->toBe(1);

    // PL-6X.2 (0.4): the Portal Brand has one person added by a client, five client files (one with a note), one open and two fulfilled requests (one with two files).
    expect(DB::table('client_person_inviters')->count())->toBe(1)
        ->and(DB::table('client_people')->where('email', str_replace('{slug}', 'client-portal-added', STAGING_PATTERN))->value('status'))->toBe('invited')
        ->and(DB::table('brand_client_files')->count())->toBe(5)
        ->and(DB::table('file_requests')->where('status', 'open')->count())->toBe(1)
        ->and(DB::table('file_requests')->where('status', 'fulfilled')->count())->toBe(2)
        ->and(DB::table('brand_client_files')->whereNotNull('file_request_id')->count())->toBe(3);
    // PL-6X.2 B6: one file carries a note, and one request holds TWO files (kept, linked, the request fulfilled once).
    expect(DB::table('brand_client_files')->whereNotNull('note')->count())->toBe(1)
        ->and((string) DB::table('brand_client_files')->whereNotNull('note')->value('note'))->toContain('logo on a white background');
    /** @var object{id: int, status: string} $two */
    $two = DB::table('file_requests')->where('title', 'Brand photos')->first();
    expect(DB::table('brand_client_files')->where('file_request_id', $two->id)->count())->toBe(2)->and($two->status)->toBe('fulfilled');
    expect(count(stagingStore()->objects))->toBeGreaterThanOrEqual(2);

    // A second run refuses; it does not add a second world.
    $this->artisan('staging:seed-onboarding', ['--mailbox' => STAGING_PATTERN, '--password' => $password, '--switch-flags-on' => true, '--no-interaction' => true])->assertFailed();
    expect(DB::table('agencies')->where('slug', 'onboarding-staging')->count())->toBe(1);

    // The clean-up: every table is back to what it was, and the store holds nothing.
    $this->artisan('staging:clean-onboarding', ['--yes' => true])->assertSuccessful();
    $after = stagingCounts();
    $left = array_filter($after, static fn (int $n, string $t): bool => $n !== ($before[$t] ?? 0), ARRAY_FILTER_USE_BOTH);
    // Rows the product writes about people (notifications, audit rows, sessions) may stay: they are named, not hidden.
    $allowed = ['notifications', 'audit_logs', 'features', 'jobs', 'failed_jobs', 'cache', 'sessions', 'email_logs', 'push_deliveries'];
    expect(array_diff(array_keys($left), $allowed))->toBe([], 'tables not back to their old count: '.json_encode(array_diff_key($left, array_flip($allowed))));
    expect(stagingStore()->objects)->toBe([])->and(stagingStore()->uploads)->toBe([]);

    $this->artisan('staging:clean-onboarding', ['--yes' => true])->assertSuccessful();   // twice
});
