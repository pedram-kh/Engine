<?php

declare(strict_types=1);

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Boards\Models\BoardCard;
use App\Modules\Boards\Models\BoardColumn;
use App\Modules\Campaigns\Enums\AssignmentStatus;
use App\Modules\Creators\Models\Creator;
use App\Modules\Erasure\Execution\ErasureEngine;
use App\Modules\Erasure\Subject\SubjectSet;
use App\Modules\Strategy\Features\HandoffEnabled;
use App\Modules\Strategy\Models\FootageClip;
use App\Modules\Strategy\Models\FootageExtra;
use App\Modules\Strategy\Models\HandoffBrief;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Pennant\Feature;
use Tests\Support\ByteFixtures;
use Tests\Support\CreatorFixtures;
use Tests\Support\FakeFootageStorage;
use Tests\Support\Pick;
use Tests\Support\Pl61Current;
use Tests\Support\Pl62Fixtures;
use Tests\Support\Pl63Fixtures as F;
use Tests\Support\Pl63Video;
use Tests\Support\PortalClient;
use Tests\Support\PortalFixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-6X.1 part B: audio on a hook or line slot, and the "extra files" of a script. Every accepted type is checked by its BYTES.
 * The database in every run here is the one the test harness gives (sqlite in memory, or the throwaway `_test` database on pgsql).
 */

/** The ulid of the first script of the wave. */
function ex_script(array $w): string
{
    F::slots($w);

    return (string) F::as($w['user'])->getJson(F::creatorUrl($w))->assertOk()->json('data.extras.scripts.0.id');
}

/** Start, put the bytes in parts, complete. Returns the response of the completion. */
function ex_add(array $w, string $script, string $bytes, string $name, string $mime, ?string $note = null, int $expect = 200)
{
    $start = F::as($w['user'])->postJson(F::creatorUrl($w, "/scripts/{$script}/extras"), ['size' => strlen($bytes), 'filename' => $name, 'mime' => $mime] + ($note === null ? [] : ['note' => $note]))->assertCreated();
    $extra = (string) $start->json('data.extra');
    $uploadId = $w['store']->uploadIdFor(FootageExtra::query()->withoutGlobalScopes()->where('ulid', $extra)->firstOrFail()->object_key);
    $part = 1;
    for ($o = 0; $o < strlen($bytes); $o += 16_777_216, $part++) {
        $w['store']->putPart((string) $uploadId, $part, substr($bytes, $o, 16_777_216));
    }

    return [$extra, F::as($w['user'])->postJson(F::creatorUrl($w, "/extras/{$extra}/complete"))->assertStatus($expect)];
}

dataset('extra types', function (): array {
    $f = ByteFixtures::all();

    return [
        'jpg' => [$f['jpg'], 'pic.jpg', 'image/jpeg', 'photo', 'jpg'],
        'png' => [$f['png'], 'pic.png', 'image/png', 'photo', 'png'],
        'heic' => [$f['heic'], 'pic.heic', 'image/heic', 'photo', 'heic'],
        'm4a' => [$f['m4a'], 'voice.m4a', 'audio/mp4', 'audio', 'm4a'],
        'mp3' => [$f['mp3'], 'voice.mp3', 'audio/mpeg', 'audio', 'mp3'],
        'wav' => [$f['wav'], 'voice.wav', 'audio/wav', 'audio', 'wav'],
        'mp4' => [Pl63Video::bytes('mp4'), 'clip.mp4', 'video/mp4', 'video', 'mp4'],
        'mov' => [Pl63Video::bytes('mov'), 'clip.mov', 'video/quicktime', 'video', 'mov'],
    ];
});

it('accepts each of the eight types, by its bytes, and the file is ready with its kind and container', function (string $bytes, string $name, string $mime, string $kind, string $container): void {
    $w = F::sent();
    $script = ex_script($w);
    [$extra, $res] = ex_add($w, $script, $bytes, $name, $mime, 'Shot at the studio');
    $res->assertJsonPath('data.status', 'ready');
    $row = FootageExtra::query()->withoutGlobalScopes()->where('ulid', $extra)->firstOrFail();
    expect($row->status)->toBe('ready')->and($row->kind)->toBe($kind)->and($row->container)->toBe($container)->and($row->actual_bytes)->toBe(strlen($bytes))
        ->and($w['store']->objects)->toHaveCount(1);
})->with('extra types');

it('refuses a file whose bytes are not what its name and type say, whatever the name, and keeps no object', function (string $bytes, string $name, string $mime): void {
    $w = F::sent();
    $script = ex_script($w);
    [$extra, $res] = ex_add($w, $script, $bytes, $name, $mime, null, 422);
    $res->assertJsonPath('errors.0.code', 'footage.type_not_allowed');
    expect(FootageExtra::query()->withoutGlobalScopes()->where('ulid', $extra)->value('status'))->toBe('aborted')->and($w['store']->objects)->toBe([]);
})->with([
    'text called jpg' => [str_repeat('hello ', 200), 'a.jpg', 'image/jpeg'],
    'png called jpg' => [ByteFixtures::all()['png'], 'a.jpg', 'image/jpeg'],
    'wav called mp3' => [ByteFixtures::all()['wav'], 'a.mp3', 'audio/mpeg'],
    'mp3 called m4a' => [ByteFixtures::all()['mp3'], 'a.m4a', 'audio/mp4'],
    'jpg called mp4' => [ByteFixtures::all()['jpg'], 'a.mp4', 'video/mp4'],
    'pdf called heic' => [ByteFixtures::all()['pdf'], 'a.heic', 'image/heic'],
]);

it('refuses a type that is not on the list, an empty file, 2 GB plus one byte, and takes exactly 2 GB', function (): void {
    $w = F::sent();
    $script = ex_script($w);
    $url = F::creatorUrl($w, "/scripts/{$script}/extras");
    F::as($w['user'])->postJson($url, ['size' => 100, 'filename' => 'a.pdf', 'mime' => 'application/pdf'])->assertStatus(422)->assertJsonPath('errors.0.code', 'footage.type_not_allowed');
    F::as($w['user'])->postJson($url, ['size' => 0, 'filename' => 'a.jpg', 'mime' => 'image/jpeg'])->assertStatus(422)->assertJsonPath('errors.0.code', 'footage.empty');
    F::as($w['user'])->postJson($url, ['size' => 2_147_483_649, 'filename' => 'a.jpg', 'mime' => 'image/jpeg'])->assertStatus(422)->assertJsonPath('errors.0.code', 'footage.too_large');
    F::as($w['user'])->postJson($url, ['size' => 2_147_483_648, 'filename' => 'a.mp4', 'mime' => 'video/mp4'])->assertCreated();
    expect(FootageExtra::query()->withoutGlobalScopes()->count())->toBe(1);
});

it('takes 30 files per script and refuses the 31st; a removed one frees a place; another script has its own 30', function (): void {
    $w = F::sent(lines: 1);
    $script = ex_script($w);
    $url = F::creatorUrl($w, "/scripts/{$script}/extras");
    $first = null;
    for ($i = 1; $i <= 30; $i++) {
        $made = (string) F::as($w['user'])->postJson($url, ['size' => 100, 'filename' => "a{$i}.jpg", 'mime' => 'image/jpeg'])->assertCreated()->json('data.extra');
        $first ??= $made;
    }
    F::as($w['user'])->postJson($url, ['size' => 100, 'filename' => 'a31.jpg', 'mime' => 'image/jpeg'])->assertStatus(409)->assertJsonPath('errors.0.code', 'footage.extras_limit');
    F::as($w['user'])->deleteJson(F::creatorUrl($w, "/extras/{$first}"))->assertNoContent();
    F::as($w['user'])->postJson($url, ['size' => 100, 'filename' => 'a32.jpg', 'mime' => 'image/jpeg'])->assertCreated();
});

it('keeps a note to 300 characters and lets the creator change it', function (): void {
    $w = F::sent();
    $script = ex_script($w);
    $url = F::creatorUrl($w, "/scripts/{$script}/extras");
    F::as($w['user'])->postJson($url, ['size' => 100, 'filename' => 'a.jpg', 'mime' => 'image/jpeg', 'note' => str_repeat('n', 301)])->assertStatus(422)->assertJsonPath('errors.0.code', 'footage.text_too_long');
    $extra = (string) F::as($w['user'])->postJson($url, ['size' => 100, 'filename' => 'a.jpg', 'mime' => 'image/jpeg', 'note' => str_repeat('n', 300)])->assertCreated()->json('data.extra');
    F::as($w['user'])->putJson(F::creatorUrl($w, "/extras/{$extra}/note"), ['note' => str_repeat('m', 301)])->assertStatus(422);
    F::as($w['user'])->putJson(F::creatorUrl($w, "/extras/{$extra}/note"), ['note' => 'New note'])->assertOk()->assertJsonPath('data.note', 'New note');
    expect(FootageExtra::query()->withoutGlobalScopes()->where('ulid', $extra)->value('note'))->toBe('New note');
});

it('allows extras after the footage is submitted and refuses them once editing has started', function (): void {
    $w = F::sent();
    F::fillAndSubmit($w);
    $script = ex_script($w);
    ex_add($w, $script, ByteFixtures::all()['jpg'], 'late.jpg', 'image/jpeg');   // after submit, before editing: allowed
    $url = F::creatorUrl($w, "/scripts/{$script}/extras");
    $card = BoardCard::query()->where('assignment_id', $w['assignment']->id)->firstOrFail();
    foreach (['in_edits', 'client_review', 'approved'] as $stage) {
        $card->update(['column_id' => BoardColumn::query()->where('board_id', $card->board_id)->where('stage_key', $stage)->firstOrFail()->id]);
        F::as($w['user'])->postJson($url, ['size' => 100, 'filename' => 'x.jpg', 'mime' => 'image/jpeg'])->assertStatus(409)->assertJsonPath('errors.0.code', 'footage.editing_started');
        expect(F::as($w['user'])->getJson(F::creatorUrl($w))->json('data.extras.open'))->toBeFalse();
    }
});

it('shows the agency the extras with a short link, never the file name; the link is not stored', function (): void {
    $w = F::sent();
    $script = ex_script($w);
    [$extra] = ex_add($w, $script, ByteFixtures::all()['jpg'], 'secret-name.jpg', 'image/jpeg', 'A note');
    F::as($w['admin'])->postJson(F::agencyUrl($w, "/extras/{$extra}/download"))->assertStatus(409)->assertJsonPath('errors.0.code', 'footage.not_submitted');
    F::fillAndSubmit($w);

    $review = F::as($w['admin'])->getJson(F::agencyUrl($w))->assertOk();
    $item = $review->json('data.extras.scripts.0.extras.0');
    expect($item['id'])->toBe($extra)->and($item['note'])->toBe('A note')->and($item['kind'])->toBe('photo')->and($item)->not->toHaveKey('name')
        ->and($review->getContent())->not->toContain('secret-name');

    $link = F::as($w['admin'])->postJson(F::agencyUrl($w, "/extras/{$extra}/download"))->assertOk();
    expect($link->json('data.url'))->toContain('SIGNED-URL-CANARY');
    $dump = json_encode(DB::table('audit_logs')->get());
    expect($dump)->not->toContain('SIGNED-URL-CANARY')->and($dump)->not->toContain('secret-name')->and($dump)->not->toContain('A note');
});

it('tells the creator whether extras are still open: open before editing starts, closed once it has (never in the agency view)', function (): void {
    $w = F::sent();
    $script = ex_script($w);
    ex_add($w, $script, ByteFixtures::all()['jpg'], 'a.jpg', 'image/jpeg', null);
    expect(F::as($w['user'])->getJson(F::creatorUrl($w))->assertOk()->json('data.extras.open'))->toBeTrue();
    expect(F::as($w['admin'])->getJson(F::agencyUrl($w))->assertOk()->json('data.extras'))->not->toHaveKey('open');
    F::fillAndSubmit($w);
    expect(F::as($w['user'])->getJson(F::creatorUrl($w))->json('data.extras.open'))->toBeTrue();
});

it('gives the agency an inline link to SHOW an extra, only after submit, only for a reviewer of that wave, and writes no audit row', function (): void {
    $w = F::sent();
    $script = ex_script($w);
    [$extra] = ex_add($w, $script, ByteFixtures::all()['jpg'], 'secret-name.jpg', 'image/jpeg', null);
    F::as($w['admin'])->postJson(F::agencyUrl($w, "/extras/{$extra}/play"))->assertStatus(409)->assertJsonPath('errors.0.code', 'footage.not_submitted');
    F::fillAndSubmit($w);
    $before = DB::table('audit_logs')->count();
    $link = F::as($w['admin'])->postJson(F::agencyUrl($w, "/extras/{$extra}/play"))->assertOk();
    expect($link->json('data.url'))->toContain('SIGNED-URL-CANARY')->and($link->json('data.expires_in'))->toBe(900)
        ->and(DB::table('audit_logs')->count())->toBe($before)
        ->and(json_encode(DB::table('audit_logs')->get()))->not->toContain('SIGNED-URL-CANARY');
    F::as($w['admin'])->postJson(F::agencyUrl($w, '/extras/01NOSUCHEXTRAXXXXXXXXXXXX/play'))->assertStatus(404);
});

it('writes audit rows with ids, kind and bytes only: no name, no note, no link', function (): void {
    $w = F::sent();
    $script = ex_script($w);
    [$extra] = ex_add($w, $script, ByteFixtures::all()['mp3'], 'private-voice.mp3', 'audio/mpeg', 'private note text');
    F::fillAndSubmit($w);
    F::as($w['admin'])->postJson(F::agencyUrl($w, "/extras/{$extra}/download"))->assertOk();
    F::as($w['user'])->deleteJson(F::creatorUrl($w, "/extras/{$extra}"))->assertNoContent();

    $rows = AuditLog::query()->withoutGlobalScopes()->whereIn('action', ['footage_extra.added', 'footage_extra.downloaded', 'footage_extra.removed'])->get();
    expect($rows->map(fn ($r) => $r->action->value)->sort()->values()->all())->toBe(['footage_extra.added', 'footage_extra.downloaded', 'footage_extra.removed']);
    foreach ($rows as $r) {
        $json = json_encode($r->metadata);
        expect($json)->not->toContain('private')->and($json)->not->toContain('.mp3')->and($json)->not->toContain('SIGNED');
        expect(array_diff(array_keys((array) $r->metadata), ['footage_submission_id', 'script_id', 'footage_extra_id', 'extra_kind', 'extra_bytes']))->toBe([]);
    }
});

it('keeps an extra out of reach of another creator, a client person, an agency person of another agency, and a signed-out caller', function (): void {
    $w = F::sent();
    $script = ex_script($w);
    [$extra] = ex_add($w, $script, ByteFixtures::all()['jpg'], 'a.jpg', 'image/jpeg');
    $otherCreator = Creator::factory()->approved()->create();
    $otherUser = $otherCreator->user()->firstOrFail();
    $mine = F::creatorUrl($w, "/extras/{$extra}");

    // Another creator, through HER OWN assignment id or through mine: the same fixed 404, nothing changes.
    F::as($otherUser)->getJson($mine)->assertNotFound();
    F::as($otherUser)->putJson($mine.'/note', ['note' => 'mine now'])->assertNotFound();
    F::as($otherUser)->deleteJson($mine)->assertNotFound();
    F::as($otherUser)->postJson($mine.'/complete')->assertNotFound();
    expect(FootageExtra::query()->withoutGlobalScopes()->where('ulid', $extra)->value('removed_at'))->toBeNull();

    // A person of another agency cannot get a link to it (here: another creator's user has no agency role at all).
    F::fillAndSubmit($w);
    F::as($otherUser)->postJson(F::agencyUrl($w, "/extras/{$extra}/download"))->assertStatus(404);
    // Signed out.
    auth()->forgetGuards();
    app('session')->flush();
    $this->getJson($mine)->assertUnauthorized();
    $this->postJson(F::agencyUrl($w, "/extras/{$extra}/download"))->assertUnauthorized();
});

it('puts audio on a hook and a line slot, and refuses it on a B-roll slot', function (): void {
    $w = F::sent(lines: 1, broll: 1);
    $slots = F::slots($w);
    $by = fn (string $kind): array => Pick::row($slots, 'kind', $kind);
    expect($by('broll'))->not->toBeNull();
    $wav = ByteFixtures::all()['wav'];

    foreach (['hook', 'line'] as $kind) {
        $slot = $by($kind);
        $start = F::as($w['user'])->postJson(F::creatorUrl($w, "/slots/{$slot['id']}/uploads"), ['size' => strlen($wav), 'filename' => 'voice.wav', 'mime' => 'audio/wav'])->assertCreated();
        $clip = (string) $start->json('data.clip');
        $w['store']->putPart((string) $w['store']->uploadIdFor(F::clipRow($clip)->object_key), 1, $wav);
        F::as($w['user'])->postJson(F::creatorUrl($w, "/uploads/{$clip}/complete"))->assertOk();
        expect(F::clipRow($clip)->container)->toBe('wav');
    }
    F::as($w['user'])->postJson(F::creatorUrl($w, "/slots/{$by('broll')['id']}/uploads"), ['size' => strlen($wav), 'filename' => 'voice.wav', 'mime' => 'audio/wav'])
        ->assertStatus(422)->assertJsonPath('errors.0.code', 'footage.type_not_allowed');
    expect(FootageClip::query()->withoutGlobalScopes()->where('slot_id', F::slotRow($by('broll')['id'])->id)->count())->toBe(0);
});

it('checks audio on a slot by its bytes: text named .m4a is refused and nothing is kept', function (): void {
    $w = F::sent();
    $slot = Pick::row(F::slots($w), 'kind', 'hook');
    $bytes = str_repeat('not audio ', 100);
    $start = F::as($w['user'])->postJson(F::creatorUrl($w, "/slots/{$slot['id']}/uploads"), ['size' => strlen($bytes), 'filename' => 'v.m4a', 'mime' => 'audio/mp4'])->assertCreated();
    $clip = (string) $start->json('data.clip');
    $w['store']->putPart((string) $w['store']->uploadIdFor(F::clipRow($clip)->object_key), 1, $bytes);
    F::as($w['user'])->postJson(F::creatorUrl($w, "/uploads/{$clip}/complete"))->assertStatus(422);
    expect(F::clipRow($clip)->status)->toBe('aborted')->and($w['store']->objects)->toBe([]);
});

it('carries each B-roll shot type and description in the creator brief', function (): void {
    $w = F::sent(lines: 1, broll: 2);
    $brief = F::as($w['user'])->getJson("/api/v1/creators/me/assignments/{$w['assignment']->ulid}/brief")->assertOk()->json('data');
    $broll = [];
    $walk = function (array $node) use (&$walk, &$broll): void {
        foreach ($node as $key => $value) {
            if ($key === 'broll' && is_array($value)) {
                array_push($broll, ...array_values($value));
            } elseif (is_array($value)) {
                $walk($value);
            }
        }
    };
    $walk($brief);
    expect($broll)->toHaveCount(2);
    foreach ($broll as $row) {
        expect($row)->toHaveKeys(['code', 'position', 'shot_type', 'description'])->and(array_diff(array_keys($row), ['code', 'position', 'shot_type', 'description', 'ref']))->toBe([]);
    }
});

it('refuses a client person with a real portal session on every extras route, creator side and agency side, with the signed-out answer and no link', function (): void {
    $w = F::sent();
    $script = ex_script($w);
    [$extra] = ex_add($w, $script, ByteFixtures::all()['jpg'], 'a.jpg', 'image/jpeg');
    F::fillAndSubmit($w);
    $calls = $w['store']->calls;
    $probes = [
        ['getJson', F::creatorUrl($w), []],
        ['postJson', F::creatorUrl($w, "/scripts/{$script}/extras"), ['size' => 100, 'filename' => 'x.jpg', 'mime' => 'image/jpeg']],
        ['getJson', F::creatorUrl($w, "/extras/{$extra}"), []],
        ['postJson', F::creatorUrl($w, "/extras/{$extra}/parts"), ['numbers' => [1]]],
        ['postJson', F::creatorUrl($w, "/extras/{$extra}/complete"), []],
        ['putJson', F::creatorUrl($w, "/extras/{$extra}/note"), ['note' => 'x']],
        ['deleteJson', F::creatorUrl($w, "/extras/{$extra}"), []],
        ['getJson', F::agencyUrl($w), []],
        ['postJson', F::agencyUrl($w, "/extras/{$extra}/download"), []],
        ['postJson', F::agencyUrl($w, "/extras/{$extra}/play"), []],
    ];
    /** @var array<int, array{0: int, 1: string|false}> $signedOut */
    $signedOut = [];
    foreach ($probes as $i => [$method, $url, $body]) {
        auth()->forgetGuards();
        $r = Pl61Current::test()->{$method}($url, $body);
        $signedOut[$i] = [$r->getStatusCode(), $r->getContent()];
        expect($signedOut[$i][0])->toBe(401);
    }
    $this->actingAs($w['admin'], 'web')->postJson(PortalFixtures::url($w['agency'], $w['brand'], 'people'), ['name' => 'Ana Client', 'email' => 'ana@client.example.test'])->assertCreated();
    $portal = new PortalClient(PortalFixtures::current());
    auth()->forgetGuards();
    $portal->signIn(PortalClient::keyOf($w['brand']), 'ana@client.example.test')->assertOk();
    $cookie = (string) $portal->cookie;
    expect($portal->get('me')->getStatusCode())->toBe(200);
    foreach ($probes as $i => [$method, $url, $body]) {
        auth()->forgetGuards();
        $r = $this->withHeaders(['Origin' => PortalClient::ORIGIN])->withUnencryptedCookie('catalyst_portal_session', $cookie)->{$method}($url, $body);
        expect($r->getStatusCode())->toBe($signedOut[$i][0], "$method $url")->and($r->getContent())->toBe($signedOut[$i][1], "$method $url")
            ->and($r->getContent())->not->toContain(FakeFootageStorage::CANARY);
    }
    expect($w['store']->calls)->toBe($calls)->and(DB::table('audit_logs')->where('action', 'footage_extra.downloaded')->count())->toBe(0);
});

it('the sweeper closes idle and never-started extras, reopens a stuck finish, deletes the object of a closed one, and leaves a live one alone', function (): void {
    $w = F::sent();
    $script = ex_script($w);
    $url = F::creatorUrl($w, "/scripts/{$script}/extras");
    $new = fn () => (string) F::as($w['user'])->postJson($url, ['size' => 100, 'filename' => 'a.jpg', 'mime' => 'image/jpeg'])->assertCreated()->json('data.extra');
    $row = fn (string $u) => FootageExtra::query()->withoutGlobalScopes()->where('ulid', $u)->firstOrFail();
    [$live, $idle, $stuck, $never] = [$new(), $new(), $new(), $new()];
    DB::table('footage_extras')->where('ulid', $idle)->update(['expires_at' => now()->subHour()]);
    DB::table('footage_extras')->where('ulid', $stuck)->update(['status' => 'completing', 'last_activity_at' => now()->subHour()]);
    DB::table('footage_extras')->where('ulid', $never)->update(['s3_upload_id' => null, 'started_at' => now()->subHour()]);

    $this->artisan('onboarding:sweep-uploads', ['--dry-run' => true])->assertSuccessful();
    expect($row($idle)->status)->toBe('uploading');

    $this->artisan('onboarding:sweep-uploads')->assertSuccessful();
    expect($row($live)->status)->toBe('uploading')->and($row($stuck)->status)->toBe('uploading')->and($row($idle)->status)->toBe('aborted')->and($row($never)->status)->toBe('aborted')
        ->and($row($idle)->object_deleted_at)->not->toBeNull()->and($w['store']->openUploads())->toBe(3);   // live, stuck, and the never-started one (its id was blanked by this test, so the fake still holds it: no real store has one)

    // A closed row whose store call failed is retried; a removed file whose object was left behind too.
    $w['store']->down = true;
    DB::table('footage_extras')->where('ulid', $live)->update(['expires_at' => now()->subHour()]);
    $this->artisan('onboarding:sweep-uploads')->assertSuccessful();
    expect($row($live)->status)->toBe('aborted')->and($row($live)->object_deleted_at)->toBeNull();
    $w['store']->down = false;
    $this->artisan('onboarding:sweep-uploads')->assertSuccessful();
    expect($row($live)->object_deleted_at)->not->toBeNull()->and($w['store']->openUploads())->toBe(2);
});

it('with the hand-off flag off every extras route is a 404 not_found, creator and agency, and nothing is written', function (): void {
    $w = F::sent();
    $script = ex_script($w);
    [$extra] = ex_add($w, $script, ByteFixtures::all()['jpg'], 'a.jpg', 'image/jpeg');
    F::fillAndSubmit($w);
    $before = [DB::table('footage_extras')->count(), DB::table('audit_logs')->count(), $w['store']->calls];
    $creator = [
        ['postJson', F::creatorUrl($w, "/scripts/{$script}/extras")], ['getJson', F::creatorUrl($w, "/extras/{$extra}")], ['postJson', F::creatorUrl($w, "/extras/{$extra}/parts")],
        ['postJson', F::creatorUrl($w, "/extras/{$extra}/complete")], ['putJson', F::creatorUrl($w, "/extras/{$extra}/note")], ['deleteJson', F::creatorUrl($w, "/extras/{$extra}")],
    ];
    foreach ($creator as [$method, $url]) {
        Pl62Fixtures::allFlags();
        Feature::deactivate(HandoffEnabled::NAME);
        $r = Pl61Current::test()->actingAs($w['user'])->{$method}($url, ['size' => 1, 'numbers' => [1], 'note' => 'x']);
        expect($r->getStatusCode())->toBe(404, "$method $url")->and($r->json('errors.0.code'))->toBe('not_found');
    }
    Pl62Fixtures::allFlags();
    Feature::deactivate(HandoffEnabled::NAME);
    $r = Pl61Current::test()->actingAs($w['admin'])->postJson(F::agencyUrl($w, "/extras/{$extra}/download"));
    expect($r->getStatusCode())->toBe(404)->and($r->json('errors.0.code'))->toBe('not_found')
        ->and([DB::table('footage_extras')->count(), DB::table('audit_logs')->count(), $w['store']->calls])->toBe($before);
});

it('erasure KEEPS the extra files and their objects and scrubs the file name and the note', function (): void {
    $w = F::sent();
    $script = ex_script($w);
    [$extra] = ex_add($w, $script, ByteFixtures::all()['jpg'], 'Maria private holiday.jpg', 'image/jpeg', 'My home address is here');
    $keys = array_keys($w['store']->objects);
    expect($keys)->toHaveCount(1);

    (new ErasureEngine)->run(SubjectSet::resolve($w['user']));

    $row = FootageExtra::query()->withoutGlobalScopes()->where('ulid', $extra)->firstOrFail();
    expect($row->original_filename)->toBeNull()->and($row->note)->toBeNull()->and($row->status)->toBe('ready')->and($row->object_key)->toBe($keys[0])
        ->and(array_keys($w['store']->objects))->toBe($keys);
});

it('decides a file with no declared type by its extension, and every extension of the list works that way', function (string $kind, string $name, string $container): void {
    $w = F::sent();
    $script = ex_script($w);
    [$extra, $res] = ex_add($w, $script, ByteFixtures::all()[$kind], $name, '');
    $res->assertJsonPath('data.status', 'ready');
    expect(FootageExtra::query()->withoutGlobalScopes()->where('ulid', $extra)->value('container'))->toBe($container);
})->with([
    ['jpg', 'a.JPG', 'jpg'], ['jpg', 'a.jpeg', 'jpg'], ['png', 'a.png', 'png'], ['heic', 'a.heic', 'heic'], ['heic', 'a.heif', 'heic'],
    ['m4a', 'a.m4a', 'm4a'], ['mp3', 'a.mp3', 'mp3'], ['wav', 'a.wav', 'wav'],
]);

it('another creator with a brief and footage of her own still cannot read, change, remove or get a link to this extra, by its id', function (): void {
    $w = F::sent();
    $script = ex_script($w);
    [$extra] = ex_add($w, $script, ByteFixtures::all()['jpg'], 'a.jpg', 'image/jpeg', 'mine');
    F::fillAndSubmit($w);

    // A second creator in the same wave, with a brief of her own (a copy of the first one's row) and her own footage record.
    $second = Creator::factory()->approved()->create();
    $assignment = CreatorFixtures::assign($w['campaign'], $second, AssignmentStatus::Contracted);
    $slot = CreatorFixtures::slot($w, $second);
    $copy = $w['brief']->replicate(['ulid', 'wave_creator_id', 'assignment_id', 'creator_id']);
    $copy->forceFill(['ulid' => (string) Str::ulid(), 'wave_creator_id' => $slot->id, 'assignment_id' => $assignment->id, 'creator_id' => $second->id, 'acknowledged_at' => now()])->save();
    $user = $second->user()->firstOrFail();
    $base = "/api/v1/creators/me/assignments/{$assignment->ulid}/footage";
    F::as($user)->getJson($base)->assertOk();   // her own footage record now exists

    $calls = $w['store']->calls;
    F::as($user)->getJson("{$base}/extras/{$extra}")->assertNotFound();
    F::as($user)->postJson("{$base}/extras/{$extra}/parts", ['numbers' => [1]])->assertNotFound();
    F::as($user)->postJson("{$base}/extras/{$extra}/complete")->assertNotFound();
    F::as($user)->putJson("{$base}/extras/{$extra}/note", ['note' => 'hers now'])->assertNotFound();
    F::as($user)->deleteJson("{$base}/extras/{$extra}")->assertNotFound();
    $mine = FootageExtra::query()->withoutGlobalScopes()->where('ulid', $extra)->firstOrFail();
    expect($mine->note)->toBe('mine')->and($mine->removed_at)->toBeNull()->and($w['store']->calls)->toBe($calls);
    // The agency, through the OTHER creator's slot, cannot get a link to it either.
    F::as($w['admin'])->postJson(F::agencyUrl($w, "/extras/{$extra}/download", $slot))->assertNotFound();
    expect($w['store']->calls)->toBe($calls);
    unset($copy);
    expect(HandoffBrief::query()->withoutGlobalScopes()->count())->toBe(2);
});
