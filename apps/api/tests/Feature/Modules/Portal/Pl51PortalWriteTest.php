<?php

declare(strict_types=1);

use App\Modules\Portal\Services\BrandPortalAddress;
use App\Modules\Strategy\Enums\ScriptStatus;
use App\Modules\Strategy\Models\WaveClientAnswer;
use App\Modules\Strategy\Models\WaveConcept;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Strategy\Services\ClientAnswerService;
use Database\Seeders\Pl42WalkSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\PortalClient;
use Tests\Support\PortalFixtures;
use Tests\Support\PortalJson;
use Tests\Support\PortalWorld;
use Tests\Support\SharingFixtures as Sh;
use Tests\Support\StrategyFixtures as S;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-5.1 S6: the portal's write routes for answers. Break-reverts: pl-5-1-break-reverts.md. The wall test (PortalWallTest) walks every route
 * with an agency, admin and creator session and a client session on every other route; the routes here are pinned there.
 */

function pl51Ids(array $w): array
{
    $wv = $w['wave']->ulid;
    $sk = $w['sk'];
    $concept = $w['anna']->get("waves/{$wv}/markets/{$sk}/concepts")->json('data.0');
    $creators = PortalJson::rows($w['anna']->get("waves/{$wv}/markets/{$sk}/creators"));
    $withScript = collect($creators)->first(fn (array $c): bool => ($c['scripts'] ?? []) !== []);

    return [$wv, $sk, $concept, $creators[0], $withScript];
}

function pl51Rid(): string
{
    return (string) Str::uuid();
}

it('answers a concept copy: the exact fields back, the person\'s own id on the row, nothing about the agency', function (): void {
    $w = PortalWorld::build();
    [$wv, $sk, $concept] = pl51Ids($w);
    $copy = (int) DB::table('wave_concept_versions')->join('wave_concepts as c', 'c.id', '=', 'wave_concept_versions.concept_id')->where('c.ulid', $concept['id'])->max('wave_concept_versions.number');

    $r = $w['anna']->post("waves/{$wv}/markets/{$sk}/concepts/{$concept['id']}/answer", ['status' => 'approved', 'copy' => $copy, 'request_id' => pl51Rid()])->assertOk();
    expect(array_keys($r->json('data')))->toBe(['item', 'status', 'answered_at', 'copy', 'recorded'])
        ->and($r->json('data.status'))->toBe('approved')->and($r->json('data.recorded'))->toBeTrue()->and($r->json('data.copy'))->toBe($copy)
        ->and($r->headers->get('Cache-Control'))->toContain('no-store');
    $row = WaveClientAnswer::query()->latest('id')->firstOrFail();
    expect($row->by_kind)->toBe('client')->and($row->client_person_id)->not->toBeNull()->and($row->recorded_by_user_id)->toBeNull();
    foreach (['agency', 'board', 'note'] as $word) {
        expect(strtolower(PortalJson::body($r)))->not->toContain($word);
    }
});

it('refuses an answer on a copy that is not the newest sent one, with a code the web can explain; "Send new version" is what moves it', function (): void {
    $w = PortalWorld::build();
    [$wv, $sk, $concept] = pl51Ids($w);
    $url = "waves/{$wv}/markets/{$sk}/concepts/{$concept['id']}/answer";
    $w['anna']->post($url, ['status' => 'approved', 'copy' => 1, 'request_id' => pl51Rid()])->assertOk();

    $model = WaveConcept::query()->where('ulid', $concept['id'])->firstOrFail();
    $model->forceFill(['hook' => 'A different hook'])->save();
    app(ClientAnswerService::class)->sendNewConceptVersion($w['brand'], $w['wave'], $concept['id'], $w['manager']);

    $r = $w['anna']->post($url, ['status' => 'approved', 'copy' => 1, 'request_id' => pl51Rid()])->assertStatus(409);
    expect($r->json('errors.0.code'))->toBe('concept.version_changed')->and($r->json('errors.0.meta.latest'))->toBe(2);
    $w['anna']->post($url, ['status' => 'approved', 'copy' => 2, 'request_id' => pl51Rid()])->assertOk();
});

it('a retry with the same request id writes once', function (): void {
    $w = PortalWorld::build();
    [$wv, $sk, $concept] = pl51Ids($w);
    $url = "waves/{$wv}/markets/{$sk}/concepts/{$concept['id']}/answer";
    $rid = pl51Rid();
    $before = WaveClientAnswer::query()->count();
    $w['anna']->post($url, ['status' => 'changes_requested', 'copy' => 1, 'reason' => 'Shorter please', 'request_id' => $rid])->assertOk()->assertJsonPath('data.recorded', true);
    $w['anna']->post($url, ['status' => 'changes_requested', 'copy' => 1, 'reason' => 'Shorter please', 'request_id' => $rid])->assertOk()->assertJsonPath('data.recorded', false);
    expect(WaveClientAnswer::query()->count())->toBe($before + 1);
});

it('the same 404, byte for byte, for a missing, unticked, foreign, other-market and no-longer-shared target, before the body is read', function (): void {
    $w = PortalWorld::build();
    [$wv, $sk, $concept, $creator, $withScript] = pl51Ids($w);
    $body = ['status' => 'approved', 'copy' => 1, 'request_id' => pl51Rid()];
    $bad = ['nonsense' => 1]; // an invalid body must not change the answer for a bad target

    $cases = [
        'missing concept' => ["waves/{$wv}/markets/{$sk}/concepts/01ARZ3NDEKTSV4RRFFQ69G5FAV/answer", $body],
        'missing wave' => ["waves/01ARZ3NDEKTSV4RRFFQ69G5FAV/markets/{$sk}/concepts/{$concept['id']}/answer", $body],
        'malformed key' => ["waves/{$wv}/markets/{$sk}/concepts/not-a-key/answer", $body],
        'other market' => ["waves/{$wv}/markets/{$w['nor']}/concepts/{$concept['id']}/answer", $body],
        'invalid body, bad target' => ["waves/{$wv}/markets/{$sk}/concepts/01ARZ3NDEKTSV4RRFFQ69G5FAV/answer", $bad],
        'creator missing' => ["waves/{$wv}/markets/{$sk}/creators/01ARZ3NDEKTSV4RRFFQ69G5FAV/answer", $body],
        'script missing' => ["waves/{$wv}/markets/{$sk}/creators/{$creator['id']}/scripts/01ARZ3NDEKTSV4RRFFQ69G5FAV/answer", $body],
        'script in a market that does not share Scripts (NOR)' => ["waves/{$wv}/markets/{$w['nor']}/creators/{$withScript['id']}/scripts/{$withScript['scripts'][0]['id']}/answer", $body],
    ];
    $bodies = [];
    $before = WaveClientAnswer::query()->count();
    foreach ($cases as $label => [$path, $payload]) {
        $r = $w['anna']->post($path, $payload);
        $bodies[$label] = $r->status().PortalJson::body($r);
    }
    expect(array_unique(array_values($bodies)))->toHaveCount(1, (string) json_encode(array_map(fn ($b) => substr($b, 0, 60), $bodies)))
        ->and(array_values($bodies)[0])->toStartWith('404');

    // Unticked and no-longer-shared: switch the item off, and the very same call becomes that 404.
    $ok = ['status' => 'approved', 'copy' => 1, 'request_id' => pl51Rid()];
    $w['anna']->post("waves/{$wv}/markets/{$sk}/concepts/{$concept['id']}/answer", $ok)->assertOk();
    $canonical = array_values($bodies)[0];
    Sh::concept(['agency' => $w['agency'], 'brand' => $w['brand'], 'wave' => $w['wave'], 'manager' => $w['manager']], $concept['id'], false)->assertOk();
    $r = $w['anna']->post("waves/{$wv}/markets/{$sk}/concepts/{$concept['id']}/answer", ['status' => 'approved', 'copy' => 1, 'request_id' => pl51Rid()]);
    expect($r->status().$r->getContent())->toBe($canonical);
    expect(WaveClientAnswer::query()->count())->toBe($before + 1);
});

it('another brand\'s person and another agency\'s person get the same 404 on a real target, and nothing is written', function (): void {
    $w = PortalWorld::build();
    [$wv, $sk, $concept] = pl51Ids($w);
    $other = Sh::world(); // another agency, another brand, its own person
    $person = Sh::person($other, 'zed@client.example.test');
    $c = new PortalClient(PortalFixtures::current());
    $c->signIn((string) app(BrandPortalAddress::class)->ensure($other['brand'])->public_key, 'zed@client.example.test')->assertOk();
    $before = WaveClientAnswer::query()->count();
    $r = $c->post("waves/{$wv}/markets/{$sk}/concepts/{$concept['id']}/answer", ['status' => 'approved', 'copy' => 1, 'request_id' => pl51Rid()]);
    expect($r->status())->toBe(404)->and(WaveClientAnswer::query()->count())->toBe($before);
});

it('is POST only and needs the person gate and the CSRF token', function (): void {
    $w = PortalWorld::build();
    [$wv, $sk, $concept] = pl51Ids($w);
    $url = "/api/v1/portal/waves/{$wv}/markets/{$sk}/concepts/{$concept['id']}/answer";
    foreach (['GET', 'PUT', 'PATCH', 'DELETE'] as $method) {
        expect($this->withHeaders(['Origin' => PortalClient::ORIGIN, 'Accept' => 'application/json'])->call($method, $url)->status())->toBeIn([404, 405]);
    }
    // no token: 419 (the test environment skips the check; it is switched on here, as PortalThreatGatesTest does)
    app()->detectEnvironment(fn () => 'local');
    $this->withHeaders(['Origin' => PortalClient::ORIGIN, 'Accept' => 'application/json'])->post($url, ['status' => 'approved', 'copy' => 1, 'request_id' => pl51Rid()])->assertStatus(419);
});

it('signed out, a write is 401 and writes nothing', function (): void {
    $w = PortalWorld::build(false);
    $before = WaveClientAnswer::query()->count();
    $w['anna']->post("waves/{$w['wave']->ulid}/markets/{$w['sk']}/concepts/01ARZ3NDEKTSV4RRFFQ69G5FAV/answer", ['status' => 'approved', 'copy' => 1, 'request_id' => pl51Rid()])->assertStatus(401);
    expect(WaveClientAnswer::query()->count())->toBe($before);
});

it('creators: approve, suggest another needs a reason, undo reads as awaiting; the board result never goes back to the client', function (): void {
    $w = PortalWorld::build();
    [$wv, $sk, , $creator] = pl51Ids($w);
    $url = "waves/{$wv}/markets/{$sk}/creators/{$creator['id']}/answer";
    $r = $w['anna']->post($url, ['status' => 'approved', 'request_id' => pl51Rid()])->assertOk();
    expect(array_keys($r->json('data')))->toBe(['item', 'status', 'answered_at', 'copy', 'recorded'])->and($r->json('data.item'))->toBe($creator['id']);
    $w['anna']->post($url, ['status' => 'suggest_another', 'request_id' => pl51Rid()])->assertStatus(422);
    $w['anna']->post($url, ['status' => 'suggest_another', 'reason' => 'Wrong audience', 'request_id' => pl51Rid()])->assertOk()->assertJsonPath('data.status', 'suggest_another');
    $w['anna']->post($url, ['status' => 'withdrawn', 'request_id' => pl51Rid()])->assertOk()->assertJsonPath('data.status', 'awaiting')->assertJsonPath('data.answered_at', null);
    $text = strtolower(PortalJson::body($w['anna']->post($url, ['status' => 'approved', 'request_id' => pl51Rid()])));
    foreach (['card', 'moved'] as $word) {
        expect($text)->not->toContain($word);
    }
});

it('scripts: an answer is on a version, the newest one only; a stale version is refused with its code', function (): void {
    $w = PortalWorld::build();
    [$wv, $sk, , , $withScript] = pl51Ids($w);
    expect($withScript)->not->toBeNull();
    $script = $withScript['scripts'][0];
    $url = "waves/{$wv}/markets/{$sk}/creators/{$withScript['id']}/scripts/{$script['id']}/answer";
    $latest = (int) $w['anna']->get("waves/{$wv}/markets/{$sk}/creators/{$withScript['id']}/scripts/{$script['id']}")->json('data.version');
    expect($latest)->toBeGreaterThan(0);
    $w['anna']->post($url, ['status' => 'changes_requested', 'version' => $latest, 'request_id' => pl51Rid()])->assertStatus(422);
    $w['anna']->post($url, ['status' => 'changes_requested', 'version' => $latest, 'reason' => 'Opening is slow', 'request_id' => pl51Rid()])->assertOk()->assertJsonPath('data.status', 'changes_requested')->assertJsonPath('data.copy', $latest);
    $stale = $w['anna']->post($url, ['status' => 'approved', 'version' => $latest + 1, 'request_id' => pl51Rid()]);
    expect($stale->status())->toBeIn([404, 409]);
});

it('A6: a client approval of the newest sent version makes the script Approved for the agency, with the person on the answer row; a newer version sent afterwards puts it back in client review', function (): void {
    $w = PortalWorld::build();
    [$wv, $sk, , , $withScript] = pl51Ids($w);
    $script = $withScript['scripts'][0];
    $url = "waves/{$wv}/markets/{$sk}/creators/{$withScript['id']}/scripts/{$script['id']}";
    $latest = (int) $w['anna']->get($url)->json('data.version');
    $w['anna']->post($url.'/answer', ['status' => 'changes_requested', 'version' => $latest, 'reason' => 'Opening is slow', 'request_id' => pl51Rid()])->assertOk();
    $row = WaveScript::query()->where('ulid', $script['id'])->firstOrFail();
    expect($row->status)->toBe(ScriptStatus::ChangesRequested);
    $w['anna']->post($url.'/answer', ['status' => 'approved', 'version' => $latest, 'request_id' => pl51Rid()])->assertOk();
    $row->refresh();
    expect($row->status)->toBe(ScriptStatus::Approved);
    $answer = WaveClientAnswer::query()->where('subject_kind', 'script')->where('status', 'approved')->where('by_kind', 'client')->latest('id')->firstOrFail();
    expect($answer->client_person_id)->not->toBeNull();
});

it('section answers are recorded and shown, and never touch a step', function (): void {
    $w = PortalWorld::build();
    $wv = $w['wave']->ulid;
    $steps = DB::table('wave_steps')->orderBy('id')->get()->toArray();
    $r = $w['anna']->post("waves/{$wv}/usps/answer", ['status' => 'approved', 'request_id' => pl51Rid()])->assertOk();
    expect($r->json('data.status'))->toBe('approved')->and($r->json('data.item'))->toBe('usps')
        ->and(DB::table('wave_steps')->orderBy('id')->get()->toArray())->toEqual($steps);
    // R2: a section can have changes requested; the reason is required and becomes the first comment on the section.
    $w['anna']->post("waves/{$wv}/usps/answer", ['status' => 'changes_requested', 'request_id' => pl51Rid()])->assertStatus(422);
    $cr = $w['anna']->post("waves/{$wv}/usps/answer", ['status' => 'changes_requested', 'reason' => 'USP two is unclear', 'request_id' => pl51Rid()])->assertOk();
    expect($cr->json('data.status'))->toBe('changes_requested')
        ->and(DB::table('wave_steps')->orderBy('id')->get()->toArray())->toEqual($steps)
        ->and(DB::table('wave_client_comments')->where('section_key', 'usps')->where('is_reason', true)->value('body'))->toBe('USP two is unclear');
    $w['anna']->post("waves/{$wv}/usps/answer", ['status' => 'withdrawn', 'request_id' => pl51Rid()])->assertOk()->assertJsonPath('data.status', 'awaiting');
});

it('A1: personas and matrix answer in the market they were opened in, and any one client person may undo another\'s answer; the history keeps both', function (): void {
    $w = PortalWorld::build();
    $wv = $w['wave']->ulid;
    $ben = new PortalClient(PortalFixtures::current());
    $ben->signIn($w['key'], Pl42WalkSeeder::BEN)->assertOk();
    app('auth')->forgetGuards();

    foreach (['personas', 'matrix'] as $section) {
        $url = "waves/{$wv}/markets/{$w['sk']}/{$section}/answer";
        $w['anna']->post($url, ['status' => 'approved', 'request_id' => pl51Rid()])->assertOk()->assertJsonPath('data.item', $section)->assertJsonPath('data.status', 'approved');
        $w['anna']->post($url, ['status' => 'changes_requested', 'request_id' => pl51Rid()])->assertStatus(422);
        $w['anna']->post($url, ['status' => 'changes_requested', 'reason' => 'Change the second one', 'request_id' => pl51Rid()])->assertOk()->assertJsonPath('data.status', 'changes_requested');
        // Ben undoes Anna's answer: allowed (one answer for the brand), and both people stay in the history.
        $ben->post($url, ['status' => 'withdrawn', 'request_id' => pl51Rid()])->assertOk()->assertJsonPath('data.status', 'awaiting')->assertJsonPath('data.recorded', true);
        $ben->post($url, ['status' => 'approved', 'request_id' => pl51Rid()])->assertOk()->assertJsonPath('data.status', 'approved');
        $rows = DB::table('wave_client_answers')->where('subject_kind', 'section')->where('section_key', $section)->where('market_id', $w['skId'])->orderBy('id')->get();
        expect($rows->pluck('status')->all())->toBe(['approved', 'changes_requested', 'withdrawn', 'approved'])
            ->and($rows->pluck('client_person_id')->unique()->count())->toBe(2);
    }
    // The USPs route (no market in the path) keeps working next to them.
    $w['anna']->post("waves/{$wv}/usps/answer", ['status' => 'approved', 'request_id' => pl51Rid()])->assertOk()->assertJsonPath('data.item', 'usps');
});

it('R2: the agency records a section answer on the client\'s behalf: roles, a required reason, changes requested, never a step', function (): void {
    $w = PortalWorld::build();
    $steps = DB::table('wave_steps')->orderBy('id')->get()->toArray();
    $url = S::u($w, 'sections/usps/client-answer');
    S::call($w['staff'], 'POST', $url, ['status' => 'approved', 'reason' => 'Phone call'])->assertForbidden();
    S::call($w['manager'], 'POST', $url, ['status' => 'approved'])->assertUnprocessable();
    S::call($w['manager'], 'POST', $url, ['status' => 'approved', 'reason' => '   '])->assertUnprocessable();
    S::call($w['manager'], 'POST', $url, ['status' => 'approved', 'reason' => 'Phone call', 'client_name' => 'Quirina'])->assertOk();
    S::call($w['admin'], 'POST', $url, ['status' => 'changes_requested', 'reason' => 'Email from the client', 'comment' => 'Swap USP two'])->assertOk();
    $rows = DB::table('wave_client_answers')->where('subject_kind', 'section')->orderBy('id')->get();
    assert(isset($rows[0], $rows[1]));
    expect($rows->pluck('status')->all())->toBe(['approved', 'changes_requested'])->and($rows->pluck('by_kind')->unique()->all())->toBe(['agency_on_behalf'])
        ->and($rows[0]->behalf_client_name)->toBe('Quirina')->and($rows[1]->behalf_reason)->toBe('Email from the client')
        ->and(DB::table('wave_steps')->orderBy('id')->get()->toArray())->toEqual($steps);
    S::call($w['manager'], 'POST', S::u($w, 'sections/personas/client-answer'), ['status' => 'approved', 'reason' => 'x'])->assertNotFound();   // personas need a market

    // 2.1: the agency reads the standing and the history, with who.
    $read = S::call($w['staff'], 'GET', S::u($w, 'sections-client-answers'))->assertOk()->json('data');
    expect($read)->toHaveCount(1)->and($read[0])->toMatchArray(['section' => 'usps', 'standing' => 'changes_requested', 'changed_since_approval' => false])
        ->and($read[0]['history'][0])->toMatchArray(['by' => 'agency', 'status' => 'changes_requested', 'behalf_reason' => 'Email from the client', 'reason' => 'Swap USP two'])
        ->and($read[0]['history'][1])->toMatchArray(['status' => 'approved', 'client_name' => 'Quirina'])
        ->and($read[0]['history'][0])->not->toHaveKey('content_hash');
});

it('has a named rate limit per person on the writes', function (): void {
    $w = PortalWorld::build();
    [$wv, $sk, $concept] = pl51Ids($w);
    Cache::flush();
    $url = "waves/{$wv}/markets/{$sk}/concepts/{$concept['id']}/answer";
    $last = 0;
    for ($i = 0; $i < 62; $i++) {
        $last = $w['anna']->post($url, ['status' => 'approved', 'copy' => 1, 'request_id' => pl51Rid()])->status();
        if ($last === 429) {
            break;
        }
    }
    expect($last)->toBe(429);
});
