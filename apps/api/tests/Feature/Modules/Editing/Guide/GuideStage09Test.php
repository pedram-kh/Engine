<?php

declare(strict_types=1);

use App\Core\Tenancy\TenancyContext;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Brands\Models\Brand;
use App\Modules\Editing\Models\ClientAdBatch;
use App\Modules\Editing\Models\ClientAdBatchItem;
use App\Modules\Editing\Models\ClientAdSubmission;
use App\Modules\Editing\Models\EditingComment;
use App\Modules\Editing\Models\EditingJob;
use App\Modules\Editing\Services\ClientAdBatchProgress;
use App\Modules\Editing\Services\ClientAdDrafts;
use App\Modules\Editing\Services\ClientAdLibrary;
use App\Modules\Editing\Services\ClientAdWall;
use App\Modules\Identity\Models\User;
use App\Modules\Portal\Models\ClientPerson;
use Database\Seeders\GuideWalkSeeder;
use Database\Seeders\Pl63WalkSeeder;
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
 * The picture guide, stage 09 ("The client reviews the ads"): the seeder's steps "feedback", "rework", "again" and "signed"
 * (Database\Seeders\Guide\GuideStage09). The set-up is GuideStage07Test.php's, under names of this file's own (its helper functions
 * are global, and only one of the two files may be loaded in a run). The store is faked as in the PL-7.3 walk test. The statuses are
 * read with the product's own words (ClientAdBatchProgress::forAgency(), what the deliverables and the batch page show).
 */

function guide09Store(?FakeFootageStorage $set = null): FakeFootageStorage
{
    static $store = null;
    $store = $set ?? $store;

    return $store;
}

function guide09PutPart(string $url, string $bytes): void
{
    if (preg_match('/partNumber=(\d+)&uploadId=([\w-]+)/', $url, $m) === 1) {
        guide09Store()->putPart($m[2], (int) $m[1], $bytes);
    }
}

function guide09Seed(string $until): void
{
    GuideWalkSeeder::$until = $until;
    try {
        Artisan::call('db:seed', ['--class' => GuideWalkSeeder::class, '--no-interaction' => true]);
    } finally {
        GuideWalkSeeder::$until = 'batch';
    }
}

/** The agency's word for a batch, by ulid (null for none). */
function guide09Status(?string $ulid): ?string
{
    $batch = $ulid === null ? null : ClientAdBatch::query()->withoutGlobalScopes()->where('ulid', $ulid)->first();

    return $batch === null ? null : ClientAdBatchProgress::forAgency(collect([$batch]))[$batch->id];
}

/** The example's batch's submissions, oldest first: the sending, the counts, and whether it went to the editor. */
function guide09Submissions(): array
{
    $batch = ClientAdBatch::query()->withoutGlobalScopes()->where('ulid', GuideWalkSeeder::ids()['batch'])->firstOrFail();

    return ClientAdSubmission::query()->withoutGlobalScopes()->where('batch_id', $batch->id)->orderBy('id')->get()
        ->map(static fn (ClientAdSubmission $s): array => [
            'send' => $s->send_number, 'approved' => $s->approved_count, 'changes' => $s->changes_count, 'forwarded' => $s->forwarded_at !== null,
        ])->all();
}

function guide09MiraJob(): string
{
    return (string) EditingJob::query()->withoutGlobalScopes()->where('ulid', GuideWalkSeeder::ids()['job'])->value('state');
}

beforeEach(function (): void {
    Mail::fake();
    Storage::fake('media');
    guide09Store(Pl63Fixtures::store());
    $put = static fn (string $url, string $bytes) => guide09PutPart($url, $bytes);
    Pl63WalkSeeder::$putPart = $put;
    OnboardingScenes::$put = $put;
    Http::fake(static function (Request $request) {
        guide09PutPart($request->url(), $request->body());

        return Http::response('', 200, ['ETag' => '"'.md5($request->body()).'"']);
    });
});

afterEach(function (): void {
    Pl63WalkSeeder::$putPart = null;
    OnboardingScenes::$put = null;
    GuideWalkSeeder::$until = 'batch';
});

it('walks the example\'s batch through feedback, rework, again and signed, one agency status per step', function (): void {
    guide09Seed('batch');
    $ids = GuideWalkSeeder::ids();
    // The step "batch" (the pilot 09-09): sent, Vera not done. Nothing of stage 09's steps yet.
    expect(guide09Status($ids['batch']))->toBe('with_client')
        ->and(guide09Submissions())->toBe([])
        ->and($ids['s09_item_c'])->not->toBeNull()
        ->and($ids['s09_withdrawn'])->toBeNull();

    // "feedback": Vera decided Hook C and submitted: one change, two approvals. Ada answered her comment and wrote to Edna.
    guide09Seed('feedback');
    $first = ClientAdBatchItem::query()->withoutGlobalScopes()->where('ulid', $ids['item'])->firstOrFail();
    $replies = EditingComment::query()->withoutGlobalScopes()->whereNotNull('parent_id')->where('author_kind', EditingComment::BY_AGENCY)
        ->where('audience', EditingComment::CLIENT)->pluck('body')->all();
    expect(guide09Status($ids['batch']))->toBe('feedback')
        ->and(guide09Submissions())->toBe([['send' => 1, 'approved' => 2, 'changes' => 1, 'forwarded' => false]])
        ->and($replies)->toBe(['Thanks, Vera. We will make the label bigger and keep it on screen longer.'])
        // The internal comment is on the version Vera judged, held for "Send to editor"; the brand's audience has no such comment.
        ->and(EditingComment::query()->withoutGlobalScopes()->where('audience', EditingComment::INTERNAL)->where('ad_version_id', $first->ad_version_id)
            ->whereNotNull('held_submission_id')->count())->toBe(1)
        ->and(EditingComment::query()->withoutGlobalScopes()->where('audience', EditingComment::CLIENT)->where('body', 'like', 'Edna,%')->count())->toBe(0)
        ->and(guide09MiraJob())->toBe(EditingJob::APPROVED);

    // "rework": the changes went to Edna with Ada's note; the job is hers again.
    guide09Seed('rework');
    expect(guide09Status($ids['batch']))->toBe('with_editor')
        ->and(guide09Submissions()[0]['forwarded'])->toBeTrue()
        ->and(guide09MiraJob())->toBe(EditingJob::CHANGES_REQUESTED)
        ->and(DB::table('editing_ad_decisions')->where('decided_by_kind', 'agency')->where('note', 'like', 'Start on the close-up%')->count())->toBe(1);

    // "again": Edna's new version is in and approved by Ada: ready to send again. Summer holds the four other statuses' batches.
    guide09Seed('again');
    $ids = GuideWalkSeeder::ids();
    $campaign = DB::table('waves')->where('name', GuideWalkSeeder::SUMMER)->value('campaign_id');
    expect(guide09Status($ids['batch']))->toBe('send_again')
        ->and(guide09MiraJob())->toBe(EditingJob::APPROVED)
        ->and(guide09Status($ids['s09_withdrawn']))->toBe('withdrawn')
        ->and(guide09Status($ids['s09_approved']))->toBe('with_client')
        ->and(guide09Status($ids['s09_editor']))->toBe('with_editor')
        ->and(guide09Status($ids['s09_version']))->toBe('new_version')
        // Summer's campaign is the wave's own, active; the two-creator batch holds two jobs and six ads.
        ->and(DB::table('campaigns')->where('id', $campaign)->value('status'))->toBe('active')
        ->and(ClientAdBatchItem::query()->withoutGlobalScopes()->where('batch_id', ClientAdBatch::query()->withoutGlobalScopes()->where('ulid', $ids['s09_approved'])->value('id'))
            ->distinct()->count('job_id'))->toBe(2)
        ->and(ClientAdBatchItem::query()->withoutGlobalScopes()->where('batch_id', ClientAdBatch::query()->withoutGlobalScopes()->where('ulid', $ids['s09_approved'])->value('id'))
            ->count())->toBe(6);

    // "signed": sent again and approved; Summer's two-creator batch approved too; the other three unchanged.
    guide09Seed('signed');
    expect(guide09Status($ids['batch']))->toBe('approved')
        ->and(guide09Submissions())->toBe([
            ['send' => 1, 'approved' => 2, 'changes' => 1, 'forwarded' => true],
            ['send' => 2, 'approved' => 1, 'changes' => 0, 'forwarded' => false],
        ])
        ->and(guide09Status($ids['s09_approved']))->toBe('approved')
        ->and(guide09Status($ids['s09_withdrawn']))->toBe('withdrawn')
        ->and(guide09Status($ids['s09_editor']))->toBe('with_editor')
        ->and(guide09Status($ids['s09_version']))->toBe('new_version');

    // The agency's ad library (09-17): the example's wave first (it holds the newest approval), then Summer. Every ad the brand approved:
    // Mira's three, the six of Summer's two-creator batch, and the two Vera approved in each of the batches she sent changes on.
    $agency = Agency::query()->where('slug', GuideWalkSeeder::AGENCY_SLUG)->firstOrFail();
    $brand = Brand::query()->withoutGlobalScopes()->where('ulid', $ids['brand'])->firstOrFail();
    $ada = User::query()->where('email', GuideWalkSeeder::ADA)->firstOrFail();
    $library = app(TenancyContext::class)->runAs($agency->id, fn (): array => app(ClientAdLibrary::class)->forAgency($agency, $ada, $brand->ulid, null));
    $waves = array_values(array_unique(array_map(static fn (array $i): string => (string) $i['wave']['name'], $library['items'])));
    expect($waves)->toBe([GuideWalkSeeder::WAVE, GuideWalkSeeder::SUMMER])
        ->and(count($library['items']))->toBe(13);

    // Invented people only: every account at the guide's domain, the brand's people at Oatvane's.
    expect(User::query()->where('email', 'not like', '%'.GuideWalkSeeder::DOMAIN)->count())->toBe(0)
        ->and(User::query()->where('email', 'like', '%'.GuideWalkSeeder::DOMAIN)->count())->toBeGreaterThan(0)
        ->and(ClientPerson::query()->withoutGlobalScopes()->where('email', 'not like', '%@oatvane.example.test')->count())->toBe(0);
});

it('feedback: goes on from a Hook C that 09-10\'s picture already approved in the portal', function (): void {
    guide09Seed('batch');
    $ids = GuideWalkSeeder::ids();
    // What 09-10's prepare does: Vera presses Approve on Hook C (the portal's own call, after the same wall).
    $vera = ClientPerson::query()->withoutGlobalScopes()->where('email_normalized', GuideWalkSeeder::VERA)->firstOrFail();
    app('auth')->forgetGuards();
    app(TenancyContext::class)->forget();
    $found = ClientAdWall::item($vera, (string) $ids['s09_item_c']) ?? throw new RuntimeException('The portal cannot see Hook C.');
    app(ClientAdDrafts::class)->decide($vera, $found['item'], 'approved', null, 0);
    expect(DB::table('client_ad_drafts')->where('item_id', $found['item']->id)->value('revision'))->toBe(1);

    // A second decision from the step would be refused (ClientAdDrafts::decide() asks for the draft's revision, 0 from the seeder:
    // "Someone at your company changed this decision"), so the step going through shows it left Hook C as the page set it.
    guide09Seed('feedback');

    expect(guide09Submissions())->toBe([['send' => 1, 'approved' => 2, 'changes' => 1, 'forwarded' => false]])
        ->and(DB::table('editing_ad_decisions')->where('ad_id', $found['item']->ad_id)->whereNotNull('client_submission_id')->value('decision'))->toBe('approved');
});
