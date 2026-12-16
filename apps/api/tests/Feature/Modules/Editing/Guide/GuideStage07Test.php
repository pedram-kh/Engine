<?php

declare(strict_types=1);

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
 * The picture guide, stage 07 ("The brief and the footage"): the seeder's steps "handoff", "brief" and "footage"
 * (Database\Seeders\Guide\GuideStage07). The set-up is GuideWalkSeederTest.php's, under names of this file's own (its helper
 * functions are global, and only one of the two files may be loaded in a run). The store is faked as in the PL-7.3 walk test.
 */

function guide07Store(?FakeFootageStorage $set = null): FakeFootageStorage
{
    static $store = null;
    $store = $set ?? $store;

    return $store;
}

function guide07PutPart(string $url, string $bytes): void
{
    if (preg_match('/partNumber=(\d+)&uploadId=([\w-]+)/', $url, $m) === 1) {
        guide07Store()->putPart($m[2], (int) $m[1], $bytes);
    }
}

function guide07Seed(string $until): void
{
    GuideWalkSeeder::$until = $until;
    try {
        Artisan::call('db:seed', ['--class' => GuideWalkSeeder::class, '--no-interaction' => true]);
    } finally {
        GuideWalkSeeder::$until = 'batch';
    }
}

/** @return array{status: string|null, note: string|null} Lena Varga's job on the wave's campaign, and the agency's note to her. */
function guide07Lena(): array
{
    $row = DB::table('campaign_assignments')->where('ulid', GuideWalkSeeder::ids()['lena_assignment']);
    $id = (clone $row)->value('id');

    return [
        'status' => $id === null ? null : (string) (clone $row)->value('status'),
        'note' => $id === null ? null : DB::table('assignment_not_selected_notices')->where('assignment_id', $id)->value('note'),
    ];
}

/**
 * Mira's job on the wave's campaign and her brief: the job's state, when she pressed "I have read it", and her footage.
 *
 * @return array{job: string, brief: string|null, acknowledged_at: mixed, footage: mixed}
 */
function guide07Mira(): array
{
    $ids = GuideWalkSeeder::ids();
    $brief = DB::table('handoff_briefs')->where('wave_creator_id', DB::table('wave_creators')->where('ulid', $ids['slot'])->value('id'));
    $id = (clone $brief)->value('id');

    return [
        'job' => (string) DB::table('campaign_assignments')->where('ulid', $ids['assignment'])->value('status'),
        'brief' => $id === null ? null : 'sent',
        'acknowledged_at' => $id === null ? null : (clone $brief)->value('acknowledged_at'),
        'footage' => $id === null ? null : DB::table('footage_submissions')->where('brief_id', $id)->value('state'),
    ];
}

beforeEach(function (): void {
    Mail::fake();
    Storage::fake('media');
    guide07Store(Pl63Fixtures::store());
    $put = static fn (string $url, string $bytes) => guide07PutPart($url, $bytes);
    Pl63WalkSeeder::$putPart = $put;
    OnboardingScenes::$put = $put;
    Http::fake(static function (Request $request) {
        guide07PutPart($request->url(), $request->body());

        return Http::response('', 200, ['ETag' => '"'.md5($request->body()).'"']);
    });
});

afterEach(function (): void {
    Pl63WalkSeeder::$putPart = null;
    OnboardingScenes::$put = null;
    GuideWalkSeeder::$until = 'batch';
});

it('handoff: Vera approves Mira and her script, not Lena; the dates and notes are set and nothing is sent', function (): void {
    guide07Seed('handoff');
    $wave = DB::table('waves')->where('name', GuideWalkSeeder::WAVE)->value('id');
    $settings = DB::table('wave_handoff_settings')->where('wave_id', $wave);
    $ids = GuideWalkSeeder::ids();
    // Vera's answers in the portal (the client's answers on creators: ClientAnswers::creatorNewest() reads these first).
    $decided = DB::table('wave_client_answers')->where('subject_kind', 'creator')->where('status', 'approved')->pluck('wave_creator_id')->all();
    $mira = DB::table('wave_creators')->where('ulid', $ids['slot'])->value('id');
    $lena = DB::table('wave_creators')->where('ulid', $ids['lena_slot'])->value('id');

    expect((clone $settings)->value('ack_by_on'))->not->toBeNull()
        ->and((string) (clone $settings)->value('creator_notes'))->toStartWith('Film in daylight')
        ->and(DB::table('wave_scripts')->where('ulid', $ids['script'])->value('status'))->toBe('approved')
        // Vera decided on Mira (positive control) and on nobody else: not on Lena.
        ->and($decided)->toContain($mira)
        ->and($lena)->not->toBeNull()
        ->and($decided)->not->toContain($lena)
        // Nothing is sent yet: no brief, and Lena is still a candidate (her job ends only at the step "brief", below).
        ->and(guide07Mira()['brief'])->toBeNull()
        ->and(guide07Lena())->toBe(['status' => 'contracted', 'note' => null]);
});

it('brief: the brief goes to Mira, unread; Lena is told she was not selected, with the note her page shows', function (): void {
    guide07Seed('brief');
    $mira = guide07Mira();

    expect($mira['brief'])->toBe('sent')
        ->and($mira['acknowledged_at'])->toBeNull()
        ->and($mira['footage'] === null || $mira['footage'] === 'not_started')->toBeTrue()
        // Lena's job ends as "not selected" (cancelled underneath) with the note; Mira's does not (the same call never touched her).
        ->and(guide07Lena())->toBe(['status' => 'cancelled', 'note' => GuideWalkSeeder::S07_LENA_NOTE])
        ->and($mira['job'])->not->toBe('cancelled')
        ->and(DB::table('assignment_not_selected_notices')->count())->toBe(1)
        // The ids of 07-04 and 07-10 are there, and they are Lena's, not Mira's.
        ->and(GuideWalkSeeder::ids()['lena_assignment'])->not->toBe(GuideWalkSeeder::ids()['assignment']);
});

it('footage: Mira presses "I have read it", uploads a clip for every hook and line, and submits', function (): void {
    guide07Seed('footage');
    $mira = guide07Mira();
    $slots = DB::table('footage_slots')->where('submission_id', DB::table('footage_submissions')->where('state', 'submitted')->value('id'));

    expect($mira['acknowledged_at'])->not->toBeNull()
        ->and($mira['footage'])->toBe('submitted')
        // Three hooks and four lines, each with its clip (fillFootage gives every required slot a video).
        ->and((clone $slots)->whereIn('kind', ['hook', 'line'])->count())->toBe(7)
        ->and((clone $slots)->whereIn('kind', ['hook', 'line'])->whereNotNull('current_clip_id')->count())->toBe(7)
        // Nobody reviewed it yet: no slot approved (positive control above: the seven are there), so stage 08's step "job" approves.
        ->and((clone $slots)->where('state', 'approved')->count())->toBe(0);
});

it('footage: works from a brief that 07-08 already acknowledged in the page (read, not submitted)', function (): void {
    guide07Seed('brief');
    $ids = GuideWalkSeeder::ids();
    // What 07-08's prepare does: Mira presses "I have read it", by her app's own call.
    $user = User::query()->where('email', GuideWalkSeeder::MIRA)->firstOrFail();
    (new Pl73WalkSeeder)->request($user, 'POST', "/api/v1/creators/me/assignments/{$ids['assignment']}/brief/acknowledge");
    $confirmed = guide07Mira()['acknowledged_at'];
    expect($confirmed)->not->toBeNull()
        ->and(guide07Mira()['footage'])->not->toBe('submitted');

    $this->travel(5)->minutes();
    guide07Seed('footage');

    // Submitted, and the time of "I have read it" is still the one made in the page. (The step skips its own acknowledge here; the
    // product's acknowledge is idempotent too, so a second one would not move the time either: this case proves the path, not the skip.)
    expect(guide07Mira())->toMatchArray(['acknowledged_at' => $confirmed, 'footage' => 'submitted']);
});
