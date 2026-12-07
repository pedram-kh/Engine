<?php

declare(strict_types=1);

use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Footage\FootageReviewService;
use App\Modules\Strategy\Footage\FootageSniffer;
use App\Modules\Strategy\Models\WaveCreator;
use App\Modules\Waves\Models\Wave;
use Database\Seeders\Pl32WalkSeeder;
use Database\Seeders\Pl63WalkCleanupSeeder;
use Database\Seeders\Pl63WalkSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeFootageStorage;
use Tests\Support\Pl63Fixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/* PL-6.3: the walk seeder writes every footage state through the product's own calls with real video files; idempotent; cleaned by its own seeder. */

function walkStore(?FakeFootageStorage $set = null): FakeFootageStorage
{
    static $store = null;
    $store = $set ?? $store;

    return $store;
}

beforeEach(function (): void {
    Mail::fake();
    Storage::fake('media');
    walkStore(Pl63Fixtures::store());
    // The walk sends each part with a real HTTP PUT; the test sends it to the in-memory store the link names.
    Pl63WalkSeeder::$putPart = function (string $url, string $bytes): void {
        if (preg_match('/partNumber=(\d+)&uploadId=([\w-]+)/', $url, $m) !== 1) {
            throw new RuntimeException('A part link without a part number or an upload id.');
        }
        walkStore()->putPart($m[2], (int) $m[1], $bytes);
    };
});

afterEach(function (): void {
    Pl63WalkSeeder::$putPart = null;
});

function footageStateOf(string $local): ?string
{
    $user = User::query()->where('email', $local.Pl32WalkSeeder::DOMAIN)->firstOrFail();
    $creator = (int) DB::table('creators')->where('user_id', $user->id)->value('id');

    return DB::table('footage_submissions')->where('creator_id', $creator)->value('state');
}

it('seeds every footage state: nothing, half, submitted, re-film asked, approved, and a brief update after clips', function (): void {
    $this->seed(Pl63WalkSeeder::class);

    expect(footageStateOf('oskar'))->toBeNull()
        ->and(footageStateOf('emil'))->toBe('in_progress')
        ->and(footageStateOf('filip'))->toBe('submitted')
        ->and(footageStateOf('zuzana'))->toBe('refilm_asked')
        ->and(footageStateOf('hana'))->toBe('approved')
        ->and(footageStateOf('dana'))->toBe('submitted');

    // Half: exactly one clip of the hooks. Dana's hooks carry the "changed" mark; the clips are real MP4/MOV bytes in the store.
    $emilCreator = (int) DB::table('creators')->where('user_id', User::query()->where('email', 'emil'.Pl32WalkSeeder::DOMAIN)->value('id'))->value('id');
    $emil = DB::table('footage_submissions')->where('creator_id', $emilCreator)->value('id');
    expect(DB::table('footage_slots')->where('submission_id', $emil)->where('state', 'uploaded')->count())->toBe(1)
        ->and(DB::table('footage_slots')->where('changed_since_upload', true)->count())->toBeGreaterThanOrEqual(1)
        ->and(DB::table('footage_clips')->where('status', 'uploaded')->pluck('container')->unique()->sort()->values()->all())->toBe(['mov', 'mp4', 'wav'])
        ->and(walkStore()->objects)->not->toBeEmpty();
    foreach (walkStore()->objects as $bytes) {
        // The videos are real MP4/MOV (an "ftyp" box); the one voice take (PL-6X.2 B2) is a real WAV (RIFF ... WAVE).
        expect(substr($bytes, 4, 4) === 'ftyp' || (substr($bytes, 0, 4) === 'RIFF' && substr($bytes, 8, 4) === 'WAVE'))->toBeTrue();
    }
});

it('PL-6X.2 B2: Filip SUBMITTED his footage with a video and a voice file on one block (the review dialog shows both)', function (): void {
    $this->seed(Pl63WalkSeeder::class);
    $user = User::query()->where('email', 'filip'.Pl32WalkSeeder::DOMAIN)->firstOrFail();
    /** @var object{id: int, state: string, creator_id: int} $submission */
    $submission = DB::table('footage_submissions')->where('creator_id', (int) DB::table('creators')->where('user_id', $user->id)->value('id'))->first();
    expect($submission->state)->toBe('submitted');
    $lanes = DB::table('footage_slots')->where('submission_id', $submission->id)->whereNotNull('current_clip_id')->get(['script_id', 'kind', 'ref', 'lane'])
        ->groupBy(fn (object $r): string => $r->script_id.'|'.$r->kind.'|'.$r->ref)->map(fn ($g): array => $g->pluck('lane')->sort()->values()->all());
    expect($lanes->filter(fn (array $l): bool => $l === ['video', 'voice'])->count())->toBe(1);
    // Both files are in the agency's review of this creator, each with its own state (so each can be approved or re-filmed on its own).
    $wave = Wave::query()->withoutGlobalScopes()->where('name', 'Scripts Wave 1')->firstOrFail();
    $slot = WaveCreator::query()->withoutGlobalScopes()->where('wave_id', $wave->id)->where('creator_id', (int) $submission->creator_id)->firstOrFail();
    /** @var list<array<string, mixed>> $blocks */
    $blocks = app(FootageReviewService::class)->view($wave, $slot->ulid)['slots'];
    $both = collect($blocks)
        ->filter(fn (array $b): bool => ($b['video']['clip'] ?? null) !== null && ($b['voice']['clip'] ?? null) !== null);
    $first = (array) $both->first();
    expect($both)->toHaveCount(1)->and(data_get($first, 'video.state'))->toBe('uploaded')->and(data_get($first, 'voice.state'))->toBe('uploaded');
});

it('A10: Nora has TWO approved scripts (the second with lines and B-roll), every clip but B-roll in, not submitted; only Oskar has not read his brief', function (): void {
    $this->seed(Pl63WalkSeeder::class);
    $user = User::query()->where('email', 'nora'.Pl32WalkSeeder::DOMAIN)->firstOrFail();
    $creator = (int) DB::table('creators')->where('user_id', $user->id)->value('id');
    $submissions = DB::table('footage_submissions')->where('creator_id', $creator);
    $subId = (int) $submissions->value('id');

    expect($submissions->value('state'))->toBe('in_progress');
    $numbers = DB::table('wave_scripts')->pluck('number', 'id');
    $slots = DB::table('footage_slots')->where('submission_id', $subId)->get()->each(function (object $row) use ($numbers): void {
        $row->script_number = (int) $numbers[$row->script_id];
    });
    $by = fn (int $script, string $kind) => $slots->where('script_number', $script)->where('kind', $kind);
    expect($slots->pluck('script_number')->unique()->sort()->values()->all())->toBe([1, 2])
        ->and($by(1, 'hook'))->toHaveCount(3)->and($by(2, 'line'))->toHaveCount(2)->and($by(2, 'broll'))->toHaveCount(2)
        ->and($slots->where('kind', 'broll')->where('state', 'empty'))->toHaveCount(2)
        ->and($slots->where('kind', '!=', 'broll')->where('state', '!=', 'empty'))->toHaveCount(8);

    // Every creator who uploaded read her brief first (A2); Oskar has not.
    foreach (['nora', 'emil', 'filip', 'zuzana', 'hana', 'dana'] as $local) {
        $c = (int) DB::table('creators')->where('user_id', User::query()->where('email', $local.Pl32WalkSeeder::DOMAIN)->value('id'))->value('id');
        $wc = (int) DB::table('wave_creators')->where('creator_id', $c)->value('id');
        $this->assertNotNull(DB::table('handoff_briefs')->where('wave_creator_id', $wc)->value('acknowledged_at'), $local);
    }
    $o = (int) DB::table('creators')->where('user_id', User::query()->where('email', 'oskar'.Pl32WalkSeeder::DOMAIN)->value('id'))->value('id');
    expect(DB::table('handoff_briefs')->where('wave_creator_id', (int) DB::table('wave_creators')->where('creator_id', $o)->value('id'))->value('acknowledged_at'))->toBeNull();
});

it('is idempotent: a second run writes nothing', function (): void {
    $this->seed(Pl63WalkSeeder::class);
    $before = [DB::table('footage_clips')->count(), count(walkStore()->objects), DB::table('notifications')->count()];
    $this->seed(Pl63WalkSeeder::class);
    expect([DB::table('footage_clips')->count(), count(walkStore()->objects), DB::table('notifications')->count()])->toBe($before);
});

it('the clean-up removes the footage rows, the objects and the footage notifications, and is safe to run twice or before the seeder', function (): void {
    $this->seed(Pl63WalkCleanupSeeder::class);   // before anything: nothing to do
    $this->seed(Pl63WalkSeeder::class);
    expect(walkStore()->objects)->not->toBeEmpty();

    $this->seed(Pl63WalkCleanupSeeder::class);
    expect(DB::table('footage_submissions')->count())->toBe(0)->and(DB::table('footage_slots')->count())->toBe(0)->and(DB::table('footage_clips')->count())->toBe(0)
        ->and(walkStore()->objects)->toBe([])->and(walkStore()->uploads)->toBe([])
        ->and(DB::table('notifications')->where('type', 'handoff.footage_creator')->count())->toBe(0)
        ->and(DB::table('audit_logs')->where('action', 'like', 'handoff.footage_%')->count())->toBe(0);
    // The brief and the creators stay.
    expect(DB::table('handoff_briefs')->count())->toBeGreaterThan(0);
    $this->seed(Pl63WalkCleanupSeeder::class);   // twice
});

it('refuses any environment but local and testing, and the databases named catalyst and catalyst_demo (source pin)', function (): void {
    foreach (['Pl63WalkSeeder', 'Pl63WalkCleanupSeeder'] as $class) {
        $source = (string) file_get_contents(database_path("seeders/{$class}.php"));
        expect($source)->toContain("'catalyst'")->and($source)->toContain("'catalyst_demo'")->and($source)->toContain("['local', 'testing']");
    }
    $original = app()->environment();
    app()->detectEnvironment(fn (): string => 'production');
    try {
        expect(fn () => (new Pl63WalkSeeder)->run())->toThrow(RuntimeException::class, 'only allowed in local and testing')
            ->and(fn () => (new Pl63WalkCleanupSeeder)->run())->toThrow(RuntimeException::class, 'only allowed in local and testing');
    } finally {
        app()->detectEnvironment(fn (): string => $original);
    }
});

it('the walk\'s three video files are real: the sniffer reads them as the containers they are', function (): void {
    foreach (['pl63-clip-a.mp4' => 'mp4', 'pl63-clip-b.mp4' => 'mp4', 'pl63-clip-c.mov' => 'mov'] as $file => $container) {
        $bytes = (string) file_get_contents(database_path('seeders/walk-media/'.$file));
        expect(strlen($bytes))->toBeGreaterThan(10_000)->toBeLessThan(500_000)
            ->and(FootageSniffer::container(strlen($bytes), fn (int $s, int $l): string => substr($bytes, $s, $l)))->toBe($container);
    }
});
