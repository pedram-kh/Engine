<?php

declare(strict_types=1);

use App\Modules\Agencies\Mail\InviteAgencyUserMail;
use App\Modules\Agencies\Models\AgencyUserInvitation;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Editing\Models\EditingJob;
use App\Modules\Identity\Models\User;
use Database\Seeders\GuideWalkSeeder;
use Database\Seeders\Pl63WalkSeeder;
use Database\Seeders\Pl73WalkSeeder;
use Database\Seeders\Support\OnboardingScenes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeFootageStorage;
use Tests\Support\Pl63Fixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * The picture guide, stage 08 ("Editing"): the seeder's steps "pool", "review", "revision" and "delivered"
 * (Database\Seeders\Guide\GuideStage08). The set-up is GuideStage07Test.php's, under names of this file's own (its helper functions
 * are global, and only one of the two files may be loaded in a run). The store is faked as in the PL-7.3 walk test.
 */

function guide08Store(?FakeFootageStorage $set = null): FakeFootageStorage
{
    static $store = null;
    $store = $set ?? $store;

    return $store;
}

function guide08PutPart(string $url, string $bytes): void
{
    if (preg_match('/partNumber=(\d+)&uploadId=([\w-]+)/', $url, $m) === 1) {
        guide08Store()->putPart($m[2], (int) $m[1], $bytes);
    }
}

function guide08Seed(string $until): void
{
    GuideWalkSeeder::$until = $until;
    try {
        Artisan::call('db:seed', ['--class' => GuideWalkSeeder::class, '--no-interaction' => true]);
    } finally {
        GuideWalkSeeder::$until = 'batch';
    }
}

/**
 * Mira's editing job: its state, its editor's address, and its ads in order (state, how many versions, the current version's number).
 *
 * @return array{state: string, editor: string|null, ads: list<array{state: string, versions: int, current: int|null}>}
 */
function guide08Job(): array
{
    $job = EditingJob::query()->withoutGlobalScopes()->where('ulid', GuideWalkSeeder::ids()['job'])->firstOrFail();
    $ads = DB::table('editing_ads')->where('job_id', $job->id)->whereNull('retired_at')->orderBy('position')->get();

    return [
        'state' => (string) $job->state,
        'editor' => $job->editor_user_id === null ? null : (string) DB::table('users')->where('id', $job->editor_user_id)->value('email'),
        'ads' => array_values($ads->map(static fn (object $ad): array => [
            'state' => (string) $ad->state,
            'versions' => DB::table('editing_ad_versions')->where('ad_id', $ad->id)->where('status', 'uploaded')->count(),
            'current' => $ad->current_version_id === null ? null : (int) DB::table('editing_ad_versions')->where('id', $ad->current_version_id)->value('number'),
        ])->all()),
    ];
}

/** @return list<array{state: string, reason: string, by: string}> The job's rounds of changes, oldest first. */
function guide08Rounds(): array
{
    $job = DB::table('editing_jobs')->where('ulid', GuideWalkSeeder::ids()['job'])->value('id');

    return array_values(DB::table('editing_rounds')->where('job_id', $job)->orderBy('number')->get()
        ->map(static fn (object $r): array => ['state' => (string) $r->state, 'reason' => (string) $r->reason, 'by' => (string) $r->opened_by_kind])
        ->all());
}

/** Whether `$email` has two-step sign-in on (a confirmed secret). */
function guide08TwoStep(string $email): bool
{
    $user = User::query()->where('email', $email)->firstOrFail();

    return $user->two_factor_confirmed_at !== null && is_string($user->two_factor_secret) && $user->two_factor_secret !== '';
}

/** The editor invitations waiting for Eli: their roles (none, or one 'agency_editor'). */
function guide08EliInvitations(): array
{
    return AgencyUserInvitation::query()->where('email', GuideWalkSeeder::S08_ELI)->whereNull('accepted_at')->get()
        ->map(fn (AgencyUserInvitation $i): string => $i->role->value)->all();
}

/** Whether Fred (or Ada, the positive control) is a live member of the guide's agency. */
function guide08Member(string $email): bool
{
    $agency = DB::table('agencies')->where('slug', GuideWalkSeeder::AGENCY_SLUG)->value('id');

    return DB::table('agency_users')->where('agency_id', $agency)->whereNull('deleted_at')
        ->where('user_id', DB::table('users')->where('email', $email)->value('id'))->exists();
}

beforeEach(function (): void {
    Mail::fake();
    Storage::fake('media');
    guide08Store(Pl63Fixtures::store());
    $put = static fn (string $url, string $bytes) => guide08PutPart($url, $bytes);
    Pl63WalkSeeder::$putPart = $put;
    OnboardingScenes::$put = $put;
    Http::fake(static function (Request $request) {
        guide08PutPart($request->url(), $request->body());

        return Http::response('', 200, ['ETag' => '"'.md5($request->body()).'"']);
    });
});

afterEach(function (): void {
    Pl63WalkSeeder::$putPart = null;
    OnboardingScenes::$put = null;
    GuideWalkSeeder::$until = 'batch';
});

it('pool: the job is made and ready, with no editor and no ad; Fred Former is a staff member', function (): void {
    guide08Seed('pool');
    $job = guide08Job();

    expect($job['state'])->toBe('ready')
        ->and($job['editor'])->toBeNull()
        // No ad row yet: the product makes a job's ads when its ads are first read (EditingAds), after the job is given (below: three).
        ->and($job['ads'])->toBe([])
        ->and(guide08Member(GuideWalkSeeder::S08_FRED))->toBeTrue()
        ->and(GuideWalkSeeder::ids()['fred'])->toBe(User::query()->where('email', GuideWalkSeeder::S08_FRED)->value('ulid'));
});

it('review: Edna sends three ads in their first version; Pat removes Fred, who is told; Ada stays', function (): void {
    guide08Seed('review');
    $job = guide08Job();

    expect($job['state'])->toBe('in_review')
        ->and($job['editor'])->toBe(GuideWalkSeeder::EDNA)
        ->and(array_column($job['ads'], 'state'))->toBe(['in_review', 'in_review', 'in_review'])
        ->and(array_column($job['ads'], 'current'))->toBe([1, 1, 1])
        ->and(guide08Rounds())->toBe([])
        // Fred's membership ended (Ada's did not: the positive control), with the product's audit entry.
        ->and(guide08Member(GuideWalkSeeder::S08_FRED))->toBeFalse()
        ->and(guide08Member(GuideWalkSeeder::ADA))->toBeTrue()
        ->and(AuditLog::query()->where('action', 'agency.member_removed')->count())->toBe(1);
});

it('review: an ad 08-09 already uploaded in the page keeps its one version', function (): void {
    guide08Seed('job');
    // What 08-09's prepare does in the page: Edna uploads the first ad, by her app's own calls.
    $p73 = new Pl73WalkSeeder;
    $edna = User::query()->where('email', GuideWalkSeeder::EDNA)->firstOrFail();
    $base = '/api/v1/agencies/'.GuideWalkSeeder::ids()['agency'].'/editing';
    $job = EditingJob::query()->withoutGlobalScopes()->where('ulid', GuideWalkSeeder::ids()['job'])->firstOrFail();
    $first = $p73->adIds($edna, $base, $job)[0];
    $p73->upload($edna, $base, $first, Pl73WalkSeeder::V1, 18_000);
    expect(array_column(guide08Job()['ads'], 'versions'))->toBe([1, 0, 0]);

    guide08Seed('review');

    expect(guide08Job()['state'])->toBe('in_review')
        ->and(array_column(guide08Job()['ads'], 'versions'))->toBe([1, 1, 1]);
});

it('revision: Ada asks for a change on Hook B with a note; a round opens for Edna; Hooks A and C wait', function (): void {
    guide08Seed('revision');
    $job = guide08Job();
    // Hook B is the job's second ad, in the order of the page.
    $hookB = DB::table('editing_ads')->where('job_id', DB::table('editing_jobs')->where('ulid', GuideWalkSeeder::ids()['job'])->value('id'))
        ->orderBy('position')->offset(1)->limit(1)->value('id');

    expect($job['state'])->toBe('changes_requested')
        ->and(array_column($job['ads'], 'state'))->toBe(['in_review', 'changes_requested', 'in_review'])
        ->and(guide08Rounds())->toBe([['state' => 'open', 'reason' => 'changes_requested', 'by' => 'agency']])
        ->and(DB::table('editing_ad_decisions')->where('ad_id', $hookB)->value('note'))->toBe(GuideWalkSeeder::S08_CHANGES_NOTE)
        // One decision only, on Hook B: nothing is decided on A and C (the positive control is the line above).
        ->and(DB::table('editing_ad_decisions')->count())->toBe(1);
});

it('delivered: Edna resubmits a second version of Hook B; Ada approves every ad; nothing is sent to Oatvane', function (): void {
    guide08Seed('delivered');
    $job = guide08Job();

    expect($job['state'])->toBe('approved')
        ->and(array_column($job['ads'], 'state'))->toBe(['approved', 'approved', 'approved'])
        ->and(array_column($job['ads'], 'current'))->toBe([1, 2, 1])
        ->and(array_column($job['ads'], 'versions'))->toBe([1, 2, 1])
        ->and(guide08Rounds())->toBe([['state' => 'resubmitted', 'reason' => 'changes_requested', 'by' => 'agency']])
        // Nothing went to the client yet: the step "batch" sends (the batch id is the one GuideWalkSeeder::reached() reads).
        ->and(GuideWalkSeeder::ids()['batch'])->toBeNull()
        ->and(DB::table('client_ad_batches')->count())->toBe(0);
});

it('two-step sign-in: Ada and Pat have it from "pool" (Team and the admin app ask for it), not before; Edna never', function (): void {
    guide08Seed('footage');
    expect(guide08TwoStep(GuideWalkSeeder::ADA))->toBeFalse()
        ->and(guide08TwoStep(GuideWalkSeeder::PAT))->toBeFalse();

    guide08Seed('pool');
    expect(guide08TwoStep(GuideWalkSeeder::ADA))->toBeTrue()
        ->and(guide08TwoStep(GuideWalkSeeder::PAT))->toBeTrue()
        // Only the two the pictures need: the editor signs in with a password alone (08-17 says two-step sign-in is off for her).
        ->and(guide08TwoStep(GuideWalkSeeder::EDNA))->toBeFalse();
});

it('review: Ada sends Eli the editor invitation typed in 08-01 (08-02 is its link), once; none at "pool"', function (): void {
    guide08Seed('pool');
    expect(guide08EliInvitations())->toBe([]);

    Mail::fake();
    guide08Seed('review');
    expect(guide08EliInvitations())->toBe(['agency_editor']);
    Mail::assertQueued(InviteAgencyUserMail::class, fn (InviteAgencyUserMail $m): bool => $m->hasTo(GuideWalkSeeder::S08_ELI));
});
