<?php

declare(strict_types=1);

use App\Modules\Identity\Models\User;
use Database\Seeders\Pl63WalkSeeder;
use Database\Seeders\Pl71WalkSeeder;
use Database\Seeders\Pl72WalkSeeder;
use Database\Seeders\Pl73WalkCleanupSeeder;
use Database\Seeders\Pl73WalkSeeder;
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

/* PL-7.3 Part 4: the walk seeder builds the review states on top of the PL-7.2 world through the product's own calls. */

function pl73wStore(?FakeFootageStorage $set = null): FakeFootageStorage
{
    static $store = null;
    $store = $set ?? $store;

    return $store;
}

function pl73wPutPart(string $url, string $bytes): void
{
    if (preg_match('/partNumber=(\d+)&uploadId=([\w-]+)/', $url, $m) !== 1) {
        throw new RuntimeException('A part link without a part number or an upload id.');
    }
    pl73wStore()->putPart($m[2], (int) $m[1], $bytes);
}

/** @return array<string, array{state: string, ads: string, comments: int}> creator e-mail => its job's state, its ads' states (* = changed hook) and its comment count */
function pl73wJobs(): array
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
        $ads = DB::table('editing_ads')->where('job_id', $job->id)->whereNull('retired_at')->orderBy('position')->get(['state', 'changed_since_upload']);
        $out[explode('@', (string) $job->email)[0]] = [
            'state' => (string) $job->state,
            'ads' => implode(',', array_map(static fn (object $a): string => $a->state.($a->changed_since_upload ? '*' : ''), $ads->all())),
            'comments' => DB::table('editing_comments')->where('job_id', $job->id)->whereNull('parent_id')->count(),
            'replies' => DB::table('editing_comments')->where('job_id', $job->id)->whereNotNull('parent_id')->count(),
        ];
    }
    ksort($out);

    return $out;
}

beforeEach(function (): void {
    Mail::fake();
    Storage::fake('media');
    pl73wStore(Pl63Fixtures::store());
    $put = static fn (string $url, string $bytes) => pl73wPutPart($url, $bytes);
    Pl63WalkSeeder::$putPart = $put;
    OnboardingScenes::$put = $put;
    Http::fake(static function (Request $request) {
        pl73wPutPart($request->url(), $request->body());

        return Http::response('', 200, ['ETag' => '"'.md5($request->body()).'"']);
    });
});

afterEach(function (): void {
    Pl63WalkSeeder::$putPart = null;
    OnboardingScenes::$put = null;
    Pl73WalkSeeder::$password = null;
});

it('seeds the review states: no comment, comments with drawings, changes requested, resubmitted with a hook change, fully approved', function (): void {
    $this->seed(Pl73WalkSeeder::class);

    expect(pl73wJobs())->toBe([
        'dana' => ['state' => 'in_review', 'ads' => 'in_review,approved,in_review*', 'comments' => 1, 'replies' => 0],
        'emil' => ['state' => 'in_review', 'ads' => 'in_review,in_review,in_review', 'comments' => 4, 'replies' => 4],
        'filip' => ['state' => 'in_review', 'ads' => 'in_review,in_review,in_review', 'comments' => 0, 'replies' => 0],
        'hana' => ['state' => 'changes_requested', 'ads' => 'approved,changes_requested,changes_requested', 'comments' => 2, 'replies' => 2],
        Pl73WalkSeeder::WANDA => ['state' => 'approved', 'ads' => 'approved,approved,approved', 'comments' => 0, 'replies' => 0],
    ]);
    expect(DB::table('editing_comments')->whereNotNull('drawing')->count())->toBe(3)
        ->and(DB::table('editing_comments')->whereNotNull('done_at')->count())->toBe(1)
        ->and(DB::table('editing_comments')->whereNull('parent_id')->distinct()->count('author_user_id'))->toBe(2)
        // replies from both sides: the editors (Eli, Edna) and the reviewers (the admin, Max)
        ->and(DB::table('editing_comments')->whereNotNull('parent_id')->distinct()->count('author_user_id'))->toBe(4)
        // walk C2: Dana's ad 1 is at V2 and its V1 holds the comment (the folded "Comments from V1")
        ->and(DB::table('editing_comments')->join('editing_ad_versions', 'editing_ad_versions.id', '=', 'editing_comments.ad_version_id')
            ->whereNull('editing_comments.parent_id')->where('editing_ad_versions.number', 1)
            ->whereIn('editing_ad_versions.ad_id', DB::table('editing_ads')->whereNotNull('current_version_id')
                ->whereIn('current_version_id', DB::table('editing_ad_versions')->where('number', 2)->pluck('id'))->pluck('id'))->count())->toBeGreaterThan(0)
        ->and(DB::table('editing_rounds')->orderBy('state')->pluck('state')->all())->toBe(['open', 'resubmitted'])
        ->and(DB::table('waves')->where('name', Pl73WalkSeeder::WAVE_2)->count())->toBe(1);

    // running it again adds nothing
    $comments = DB::table('editing_comments')->count();
    $versions = DB::table('editing_ad_versions')->count();
    $this->seed(Pl73WalkSeeder::class);
    expect(DB::table('editing_comments')->count())->toBe($comments)
        ->and(DB::table('editing_ad_versions')->count())->toBe($versions);
});

it('sets the typed password, and the password is in no seeder file', function (): void {
    Pl73WalkSeeder::$password = 'typed-by-the-operator-7';
    $this->seed(Pl73WalkSeeder::class);
    expect(Hash::check('typed-by-the-operator-7', User::query()->where('email', Pl71WalkSeeder::EDNA)->firstOrFail()->password))->toBeTrue()
        ->and(Pl72WalkSeeder::$password)->toBeNull();
    foreach ([...glob(base_path('database/seeders/Pl73*.php')) ?: [], base_path('app/Console/Commands/SeedWalkPl73.php')] as $file) {
        expect(file_get_contents($file))->not->toContain('typed-by-the-operator');
    }
});

it('the clean-up removes the comments and rounds through the PL-7.2 clean-up under it', function (): void {
    $this->seed(Pl73WalkSeeder::class);
    expect(DB::table('editing_comments')->count())->toBeGreaterThan(0); // control: there is something to remove

    $this->seed(Pl73WalkCleanupSeeder::class);
    expect(DB::table('editing_ads')->count())->toBe(0)
        ->and(DB::table('editing_comments')->count())->toBe(0)
        ->and(DB::table('editing_rounds')->count())->toBe(0);
});

it('refuses a short password, and the databases named catalyst and catalyst_demo', function (): void {
    $this->artisan('walk:seed-pl73', ['password' => 'short'])->assertFailed();
    expect(DB::table('editing_comments')->count())->toBe(0);
    // control: a long enough password runs, and no password is printed
    $this->artisan('walk:seed-pl73', ['password' => 'long-enough-password'])
        ->doesntExpectOutputToContain('long-enough-password')
        ->assertSuccessful();
    expect(DB::table('editing_comments')->count())->toBeGreaterThan(0);
    $source = (string) file_get_contents(base_path('database/seeders/Pl73WalkSeeder.php')).(string) file_get_contents(base_path('database/seeders/Pl73WalkCleanupSeeder.php')).(string) file_get_contents(base_path('app/Console/Commands/SeedWalkPl73.php'));
    expect(substr_count($source, "['catalyst', 'catalyst_demo']"))->toBe(3);
});
