<?php

declare(strict_types=1);

use App\Modules\Campaigns\Enums\AssignmentStatus;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\CampaignAssignment;
use App\Modules\Creators\Models\Creator;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Features\HandoffEnabled;
use App\Modules\Strategy\Footage\FootagePresenter;
use App\Modules\Strategy\Footage\FootageSlots;
use App\Modules\Strategy\Footage\FootageSubmissions;
use App\Modules\Strategy\Models\FootageClip;
use App\Modules\Strategy\Models\FootageSlot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;
use Tests\Support\ByteFixtures;
use Tests\Support\CreatorFixtures;
use Tests\Support\FakeFootageStorage;
use Tests\Support\Pl61Current;
use Tests\Support\Pl62Fixtures;
use Tests\Support\Pl63Fixtures as F;
use Tests\Support\Pl63Video;
use Tests\Support\PortalClient;
use Tests\Support\PortalFixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-6X.1 A1: one hook, line or B-roll block holds ONE video and ONE voice file (B-roll: video only). Rows are per file (`lane`); the block
 * is what the screens and every "n of m" count. The database in every run is the one the harness gives (sqlite, or the `_test` pgsql).
 */

/** Start, put the bytes, finish: one file of one block, by the same calls the app makes. @return array<string, mixed> */
function a1_put(array $w, string $block, string $bytes, string $name, string $mime): array
{
    $start = F::as($w['user'])->postJson(F::creatorUrl($w, "/slots/{$block}/uploads"), ['size' => strlen($bytes), 'filename' => $name, 'mime' => $mime, 'last_modified' => 1700000000000])->assertCreated();
    $clip = (string) $start->json('data.clip');
    $w['store']->putPart((string) $w['store']->uploadIdFor(F::clipRow($clip)->object_key), 1, $bytes);

    return F::as($w['user'])->postJson(F::creatorUrl($w, "/uploads/{$clip}/complete"))->assertOk()->json('data');
}

function a1_voice(array $w, string $block, string $kind = 'wav'): array
{
    $mime = ['wav' => 'audio/wav', 'm4a' => 'audio/mp4', 'mp3' => 'audio/mpeg'][$kind];

    return a1_put($w, $block, ByteFixtures::all()[$kind], "voice.{$kind}", $mime);
}

/** @return array<string, mixed> the creator's view of the block */
function a1_block(array $w, string $block): array
{
    foreach (F::slots($w) as $s) {
        if ($s['id'] === $block) {
            return $s;
        }
    }
    throw new RuntimeException('no such block');
}

it('A1: a block holds a video and a voice file side by side; each has its own row, clip and state', function (): void {
    $w = F::sent();
    $block = F::slots($w)[0]['id'];
    $video = F::upload($w, $block);
    $voice = a1_voice($w, $block);

    $b = a1_block($w, $block);
    expect($b['video']['clip']['id'])->toBe($video['clip'])->and($b['voice']['clip']['id'])->toBe($voice['clip'])
        ->and($b['video']['id'])->toBe($block)->and($b['voice']['id'])->not->toBe($block)
        ->and($b['video']['clip']['container'])->toBe('mp4')->and($b['voice']['clip']['container'])->toBe('wav')
        ->and(F::slotRow($b['voice']['id'])->lane)->toBe('voice')->and(F::slotRow($block)->lane)->toBe('video')
        ->and($b['state'])->toBe('uploaded');
    // One block, two files: the counts say blocks.
    $p = F::as($w['user'])->getJson(F::creatorUrl($w))->json('data.progress');
    expect($p['total'])->toBe(3)->and($p['uploaded'])->toBe(1)->and($p['files'])->toBe(2)->and($p['required_missing'])->toBe(2);
});

it('A1: a voice file alone satisfies a hook or a line; a block with neither is named by Submit', function (): void {
    $w = F::sent();
    $slots = F::slots($w);
    a1_voice($w, $slots[0]['id'], 'm4a');
    F::upload($w, $slots[1]['id']);
    $r = F::as($w['user'])->postJson(F::creatorUrl($w, '/submit'), [])->assertStatus(422)->assertJsonPath('errors.0.code', 'footage.incomplete');
    expect($r->json('errors.0.meta.slots'))->toBe([$slots[2]['id']]);

    a1_voice($w, $slots[2]['id'], 'mp3');
    F::as($w['user'])->postJson(F::creatorUrl($w, '/submit'), [])->assertOk()->assertJsonPath('data.state', 'submitted');
});

it('A1: the agency approves each file separately; the block is approved when every file is, the footage when every block is', function (): void {
    $w = F::sent();
    $slots = F::slots($w);
    F::upload($w, $slots[0]['id']);
    a1_voice($w, $slots[0]['id']);
    F::upload($w, $slots[1]['id']);
    F::upload($w, $slots[2]['id']);
    F::as($w['user'])->postJson(F::creatorUrl($w, '/submit'), [])->assertOk();

    $files = F::reviewFiles($w);
    expect($files)->toHaveCount(4);
    foreach ($files as $f) {
        if ($f['block'] === $slots[0]['id'] && $f['lane'] === 'video') {
            continue;
        }
        F::as($w['admin'])->postJson(F::agencyUrl($w, "/clips/{$f['clip']['id']}/approve"))->assertOk();
    }
    // Every block but the first is approved; the first has an approved voice and a video still to review.
    $first = Pick_first($w, $slots[0]['id']);
    expect($first['state'])->toBe('uploaded')->and(F::submission($w)->state)->toBe('submitted');
    $p = F::as($w['admin'])->getJson(F::agencyUrl($w))->json('data.progress');
    expect($p['approved'])->toBe(2)->and($p['total'])->toBe(3)->and($p['files_approved'])->toBe(3)->and($p['files'])->toBe(4);

    $video = $first['video']['clip']['id'];
    $res = F::as($w['admin'])->postJson(F::agencyUrl($w, "/clips/{$video}/approve"))->assertOk();
    expect($res->json('data.block_state'))->toBe('approved')->and(F::submission($w)->state)->toBe('approved');
});

/** @return array<string, mixed> the agency's block entry */
function Pick_first(array $w, string $block): array
{
    foreach (F::as($w['admin'])->getJson(F::agencyUrl($w))->json('data.slots') as $b) {
        if ($b['id'] === $block) {
            return $b;
        }
    }
    throw new RuntimeException('no such block');
}

it('A1: asking to re-film ONE file needs a note, leaves the other file alone, and an approved file may go back until editing starts', function (): void {
    $w = F::sent();
    $slots = F::slots($w);
    F::upload($w, $slots[0]['id']);
    a1_voice($w, $slots[0]['id']);
    F::upload($w, $slots[1]['id']);
    F::upload($w, $slots[2]['id']);
    F::as($w['user'])->postJson(F::creatorUrl($w, '/submit'), [])->assertOk();
    $b = Pick_first($w, $slots[0]['id']);
    $voice = $b['voice']['clip']['id'];
    $video = $b['video']['clip']['id'];

    F::as($w['admin'])->postJson(F::agencyUrl($w, "/clips/{$video}/approve"))->assertOk();
    F::as($w['admin'])->postJson(F::agencyUrl($w, "/clips/{$voice}/refilm"), ['note' => ''])->assertStatus(422)->assertJsonPath('errors.0.code', 'footage.note_required');
    F::as($w['admin'])->postJson(F::agencyUrl($w, "/clips/{$voice}/refilm"), ['note' => 'Slower, please.'])->assertOk()->assertJsonPath('data.block_state', 'refilm_asked');
    $after = Pick_first($w, $slots[0]['id']);
    expect($after['video']['state'])->toBe('approved')->and($after['voice']['state'])->toBe('refilm_asked')->and($after['refilm_note'])->toBe('Slower, please.');

    // The approved video may go back as well (editing has not started).
    F::as($w['admin'])->postJson(F::agencyUrl($w, "/clips/{$video}/refilm"), ['note' => 'And the light.'])->assertOk();
    expect(Pick_first($w, $slots[0]['id'])['video']['state'])->toBe('refilm_asked');
});

it('A1: Replace is per file: a new voice file leaves the video clip as it was', function (): void {
    $w = F::sent();
    $block = F::slots($w)[0]['id'];
    $video = F::upload($w, $block);
    $first = a1_voice($w, $block, 'wav');
    $second = a1_voice($w, $block, 'mp3');

    $b = a1_block($w, $block);
    expect($b['video']['clip']['id'])->toBe($video['clip'])->and($b['voice']['clip']['id'])->toBe($second['clip'])
        ->and(F::clipRow($first['clip'])->status)->toBe('superseded')->and(F::clipRow($video['clip'])->status)->toBe('uploaded')
        ->and(FootageSlot::query()->withoutGlobalScopes()->where('ref', F::slotRow($block)->ref)->count())->toBe(2);
});

it('A1: "Send update" on a changed block sends each approved file back to review and keeps both files', function (): void {
    $w = F::sent();
    $slots = F::slots($w);
    F::upload($w, $slots[0]['id']);
    a1_voice($w, $slots[0]['id']);
    F::upload($w, $slots[1]['id']);
    F::upload($w, $slots[2]['id']);
    F::as($w['user'])->postJson(F::creatorUrl($w, '/submit'), [])->assertOk();
    foreach (F::reviewFiles($w) as $f) {
        F::as($w['admin'])->postJson(F::agencyUrl($w, "/clips/{$f['clip']['id']}/approve"))->assertOk();
    }
    expect(F::submission($w)->state)->toBe('approved');

    // The block's words change in the brief: reconcile sees a new spec hash for the block and treats every file of it the same way.
    $row = F::slotRow($slots[0]['id']);
    DB::table('footage_slots')->where('script_id', $row->script_id)->where('kind', $row->kind)->where('ref', $row->ref)->update(['spec_hash' => str_repeat('0', 40)]);
    DB::transaction(function () use ($w): void {
        FootageSlots::reconcile($w['brief']->refresh(), F::submission($w));
    });

    $rows = FootageSlot::query()->withoutGlobalScopes()->where('ref', $row->ref)->orderBy('lane')->get();
    expect($rows)->toHaveCount(2);
    foreach ($rows as $r) {
        expect($r->state)->toBe('uploaded')->and($r->changed_since_upload)->toBeTrue()->and($r->current_clip_id)->not->toBeNull();
    }
});

it('A1: one function counts blocks everywhere: the creator page, the review, the creators list and Submit agree', function (): void {
    $w = F::sent();
    $slots = F::slots($w);
    F::upload($w, $slots[0]['id']);
    a1_voice($w, $slots[0]['id']);
    a1_voice($w, $slots[1]['id']);
    $rows = FootageSubmissions::visibleSlots(F::submission($w));
    $p = FootageSubmissions::progress($rows);
    expect($p['total'])->toBe(3)->and($p['uploaded'])->toBe(2)->and($p['files'])->toBe(3)->and($p['required_missing'])->toBe(1)
        ->and(F::as($w['user'])->getJson(F::creatorUrl($w))->json('data.progress'))->toBe($p);
    $summary = FootagePresenter::summaries([$w['brief']->id])[$w['brief']->id];
    expect($summary['slots'])->toBe(3)->and($summary['filled'])->toBe(2);
});

it('A1: bytes decide the lane: a video named .m4a, audio sent as a video and a voice on B-roll leave nothing behind', function (): void {
    $w = F::sent(lines: 1, broll: 1);
    $slots = F::slots($w);
    $hook = Pick_creator($slots, 'hook');
    $broll = Pick_creator($slots, 'broll');

    // MP4 video bytes declared as audio: refused, no voice file is kept.
    $mp4 = Pl63Video::bytes();
    $start = F::as($w['user'])->postJson(F::creatorUrl($w, "/slots/{$hook}/uploads"), ['size' => strlen($mp4), 'filename' => 'v.m4a', 'mime' => 'audio/mp4'])->assertCreated();
    $clip = (string) $start->json('data.clip');
    $w['store']->putPart((string) $w['store']->uploadIdFor(F::clipRow($clip)->object_key), 1, $mp4);
    $done = F::as($w['user'])->postJson(F::creatorUrl($w, "/uploads/{$clip}/complete"));
    $done->assertStatus(422);
    expect(F::clipRow($clip)->status)->toBe('aborted')->and(F::slotRow($hook)->current_clip_id)->toBeNull()
        ->and(FootageSlot::query()->withoutGlobalScopes()->where('lane', 'voice')->whereNotNull('current_clip_id')->count())->toBe(0);

    // WAV bytes declared as a video: refused (bytes are not MP4 or MOV), the video row stays empty.
    $wav = ByteFixtures::all()['wav'];
    $start = F::as($w['user'])->postJson(F::creatorUrl($w, "/slots/{$hook}/uploads"), ['size' => strlen($wav), 'filename' => 'v.mp4', 'mime' => 'video/mp4'])->assertCreated();
    $clip2 = (string) $start->json('data.clip');
    $w['store']->putPart((string) $w['store']->uploadIdFor(F::clipRow($clip2)->object_key), 1, $wav);
    F::as($w['user'])->postJson(F::creatorUrl($w, "/uploads/{$clip2}/complete"))->assertStatus(422);
    expect(F::slotRow($hook)->state)->toBe('empty')->and(F::slotRow($hook)->current_clip_id)->toBeNull();

    // A voice file on a B-roll block: refused up front, no row made.
    F::as($w['user'])->postJson(F::creatorUrl($w, "/slots/{$broll}/uploads"), ['size' => strlen($wav), 'filename' => 'v.wav', 'mime' => 'audio/wav'])->assertStatus(422);
    expect(FootageSlot::query()->withoutGlobalScopes()->where('ref', F::slotRow($broll)->ref)->count())->toBe(1);

    // Positive control: the same WAV bytes declared as audio on the hook are accepted, and held as the block's VOICE file next to its empty video.
    $ok = a1_put($w, $hook, $wav, 'v.wav', 'audio/wav');
    $row = FootageSlot::query()->withoutGlobalScopes()->whereKey(F::clipRow($ok['clip'])->slot_id)->firstOrFail();
    expect($row->lane)->toBe('voice')->and($row->state)->toBe('uploaded')->and(F::clipRow($ok['clip'])->container)->toBe('wav')
        ->and(F::slotRow($hook)->state)->toBe('empty');
});

/** @param  array<int|string, array<string, mixed>>  $slots */
function Pick_creator(array $slots, string $kind): string
{
    foreach ($slots as $s) {
        if ($s['kind'] === $kind) {
            return $s['id'];
        }
    }
    throw new RuntimeException('no such kind');
}

it('A1 gates: another creator, a signed-out caller and the flag off reach nothing on a voice file, and no row is made', function (): void {
    $w = F::sent();
    $block = F::slots($w)[0]['id'];
    $wav = ByteFixtures::all()['wav'];
    $before = FootageSlot::query()->withoutGlobalScopes()->count();
    $other = Creator::factory()->approved()->create()->user()->firstOrFail();
    $body = ['size' => strlen($wav), 'filename' => 'v.wav', 'mime' => 'audio/wav'];

    expect(F::as($other)->postJson(F::creatorUrl($w, "/slots/{$block}/uploads"), $body)->getStatusCode())->toBe(404);
    Pl62Fixtures::allFlags();
    auth()->forgetGuards();
    expect(Pl61Current::test()->postJson(F::creatorUrl($w, "/slots/{$block}/uploads"), $body)->getStatusCode())->toBe(401);
    Pl62Fixtures::allFlags();
    Feature::deactivate(HandoffEnabled::NAME);
    expect(Pl61Current::test()->actingAs($w['user'])->postJson(F::creatorUrl($w, "/slots/{$block}/uploads"), $body)->getStatusCode())->toBe(404);
    Pl62Fixtures::allFlags();

    expect(FootageSlot::query()->withoutGlobalScopes()->count())->toBe($before)->and(FootageClip::query()->withoutGlobalScopes()->count())->toBe(0);

    // Positive control: the owner's identical call is accepted and makes exactly one voice row.
    F::as($w['user'])->postJson(F::creatorUrl($w, "/slots/{$block}/uploads"), $body)->assertCreated();
    expect(FootageSlot::query()->withoutGlobalScopes()->count())->toBe($before + 1)->and(FootageSlot::query()->withoutGlobalScopes()->where('lane', 'voice')->count())->toBe(1);
});

/** A submitted world whose first block holds a video and a voice file. @return array<string, mixed> */
function a1_twoFileWorld(): array
{
    $w = F::sent();
    $slots = F::slots($w);
    F::upload($w, $slots[0]['id']);
    a1_voice($w, $slots[0]['id']);
    F::upload($w, $slots[1]['id']);
    F::upload($w, $slots[2]['id']);
    F::as($w['user'])->postJson(F::creatorUrl($w, '/submit'), [])->assertOk();
    $files = F::reviewFiles($w);
    $in = array_values(array_filter($files, static fn (array $f): bool => $f['block'] === $slots[0]['id']));

    return $w + ['block' => $slots[0]['id'], 'videoClip' => $in[0]['clip']['id'], 'voiceClip' => $in[1]['clip']['id']];
}

it('A1 gates: another agency cannot read, approve, ask to re-film, play or download either file of a block; the owner can (positive control)', function (): void {
    $w = a1_twoFileWorld();
    $calls = $w['store']->calls;
    $probes = [];
    foreach (['videoClip', 'voiceClip'] as $which) {
        $probes[] = ['postJson', F::agencyUrl($w, "/clips/{$w[$which]}/approve"), []];
        $probes[] = ['postJson', F::agencyUrl($w, "/clips/{$w[$which]}/refilm"), ['note' => 'x']];
        $probes[] = ['postJson', F::agencyUrl($w, "/clips/{$w[$which]}/play"), []];
        $probes[] = ['postJson', F::agencyUrl($w, "/clips/{$w[$which]}/download"), []];
    }
    $probes[] = ['getJson', F::agencyUrl($w), []];
    foreach ($probes as [$method, $url, $body]) {
        $r = F::as($w['otherAdmin'])->{$method}($url, $body);
        expect($r->getStatusCode())->toBeIn([403, 404], "$method $url")
            ->and($r->getContent())->not->toContain($w['videoClip'])->and($r->getContent())->not->toContain($w['voiceClip'])
            ->and($r->getContent())->not->toContain(FakeFootageStorage::CANARY);
    }
    expect($w['store']->calls)->toBe($calls)
        ->and(FootageSlot::query()->withoutGlobalScopes()->where('state', 'approved')->count())->toBe(0)
        ->and(FootageSlot::query()->withoutGlobalScopes()->where('state', 'refilm_asked')->count())->toBe(0);

    // Positive control: the owning agency reaches both files, with a link for each and a decision for each.
    $read = F::as($w['admin'])->getJson(F::agencyUrl($w))->assertOk();
    expect($read->getContent())->toContain($w['videoClip'])->and($read->getContent())->toContain($w['voiceClip']);
    F::as($w['admin'])->postJson(F::agencyUrl($w, "/clips/{$w['voiceClip']}/play"))->assertOk();
    F::as($w['admin'])->postJson(F::agencyUrl($w, "/clips/{$w['voiceClip']}/approve"))->assertOk();
    F::as($w['admin'])->postJson(F::agencyUrl($w, "/clips/{$w['videoClip']}/refilm"), ['note' => 'Again.'])->assertOk();
});

it('A1 gates: a client person sees neither file nor the counts of a block, exactly as a signed-out caller; the agency does (positive control)', function (): void {
    $w = a1_twoFileWorld();
    $url = F::agencyUrl($w);
    auth()->forgetGuards();
    $signedOut = Pl61Current::test()->getJson($url);
    expect($signedOut->getStatusCode())->toBe(401);

    $this->actingAs($w['admin'], 'web')->postJson(PortalFixtures::url($w['agency'], $w['brand'], 'people'), ['name' => 'Ana Client', 'email' => 'ana@client.example.test'])->assertCreated();
    $portal = new PortalClient(PortalFixtures::current());
    auth()->forgetGuards();
    $portal->signIn(PortalClient::keyOf($w['brand']), 'ana@client.example.test')->assertOk();
    $cookie = (string) $portal->cookie;
    expect($cookie)->not->toBe('');
    auth()->forgetGuards();
    $r = $this->withHeaders(['Origin' => PortalClient::ORIGIN])->withUnencryptedCookie('catalyst_portal_session', $cookie)->getJson($url);
    expect($r->getStatusCode())->toBe(401)->and($r->getContent())->toBe($signedOut->getContent())
        ->and($r->getContent())->not->toContain($w['videoClip'])->and($r->getContent())->not->toContain($w['voiceClip'])
        ->and($r->getContent())->not->toContain('files_approved')->and($r->getContent())->not->toContain('"progress"');

    $agency = F::as($w['admin'])->getJson($url)->assertOk();
    expect($agency->json('data.progress.files'))->toBe(4)->and($agency->json('data.progress.total'))->toBe(3);
});

it('A1 gates: a normal (non-wave) campaign makes no query to a footage table and its payload is the same with the flag on or off; a wave creator does query them (positive control)', function (): void {
    $w = F::sent();
    $normal = Campaign::factory()->create(['agency_id' => $w['agency']->id, 'brand_id' => $w['brand']->id]);
    $creator = CreatorFixtures::invitee($normal, AssignmentStatus::Contracted);
    $assignment = CampaignAssignment::query()->withoutGlobalScopes()->where('campaign_id', $normal->id)->firstOrFail();
    $user = User::query()->findOrFail($creator->user_id);
    $sql = new ArrayObject;
    DB::listen(static function ($q) use ($sql): void {
        $sql->append($q->sql);
    });
    $touch = static fn (): array => array_values(array_filter($sql->getArrayCopy(), static fn (string $s): bool => preg_match('/(from|into|update|join) "footage_\w+"/', $s) === 1));
    $urls = ['/api/v1/creators/me/assignments', "/api/v1/creators/me/assignments/{$assignment->ulid}"];

    $on = [];
    foreach ($urls as $u) {
        Pl62Fixtures::allFlags();
        $sql->exchangeArray([]);
        $on[$u] = Pl61Current::test()->actingAs($user)->getJson($u)->assertOk()->getContent();
        expect($touch())->toBe([], $u);
    }
    foreach ($urls as $u) {
        Pl62Fixtures::allFlags();
        Feature::deactivate(HandoffEnabled::NAME);
        expect(Pl61Current::test()->actingAs($user)->getJson($u)->assertOk()->getContent())->toBe($on[$u], $u);
    }
    // The same footage routes on this normal assignment find nothing.
    Pl62Fixtures::allFlags();
    expect(Pl61Current::test()->actingAs($user)->getJson("/api/v1/creators/me/assignments/{$assignment->ulid}/footage")->getStatusCode())->toBe(404);

    // Positive control: the listener sees a footage table when a wave creator opens her footage.
    Pl62Fixtures::allFlags();
    $sql->exchangeArray([]);
    F::as($w['user'])->getJson(F::creatorUrl($w))->assertOk();
    expect($touch())->not->toBe([]);
});
