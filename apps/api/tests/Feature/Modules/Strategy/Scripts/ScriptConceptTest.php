<?php

declare(strict_types=1);

use App\Modules\Agencies\Models\Agency;
use App\Modules\Strategy\Enums\ConceptStatus;
use App\Modules\Strategy\Enums\ScriptStatus;
use App\Modules\Strategy\Handoff\HandoffRefused;
use App\Modules\Strategy\Models\WaveConcept;
use App\Modules\Strategy\Models\WaveConceptImage;
use App\Modules\Strategy\Models\WavePersona;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Strategy\Models\WaveScriptVersion;
use App\Modules\Waves\Models\Wave;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ConceptFixtures as C;
use Tests\Support\CreatorFixtures as F;
use Tests\Support\Pl62Fixtures;
use Tests\Support\ScriptFixtures as SF;
use Tests\Support\StrategyFixtures as S;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * The staging walk, part 2 (Pedram, 2026-12-21): a script names ONE concept, and it is required. Picked when the script is added; a
 * script from before stays readable and editable and is not sent until one is picked; the first in any status, another one only in
 * Draft; a sent version keeps its own copy; a concept in use is not deleted. Nothing is locked and there is no concept gate.
 */

beforeEach(function (): void {
    Mail::fake();
    Storage::fake('media');
});

/** @return array<string, mixed> a world with a slot, its concept `one` and another concept `two` of the same market */
function conceptScriptWorld(array $script = []): array
{
    $w = SF::world();
    [$slot] = SF::slot($w);
    $one = SF::concept($slot);
    $two = WaveConcept::factory()->create(['persona_id' => $one->persona_id, 'title' => 'The other idea', 'angle' => 'Another angle', 'hook' => 'Another hook', 'primary_message' => 'Another message']);

    return $w + ['slot' => $slot, 'one' => $one, 'two' => $two, 'script' => SF::script($slot, $script)];
}

it('no concept, no script: absent, empty and null are refused with "Choose a concept first." and nothing is written', function (array $body): void {
    $w = SF::world();
    [$slot] = SF::slot($w);
    SF::concept($slot);

    S::call($w['staff'], 'POST', SF::url($w), ['slot' => $slot->ulid] + $body)->assertStatus(422)
        ->assertJsonPath('errors.0.code', 'wave_script.concept_required')->assertJsonPath('errors.0.title', 'Choose a concept first.');
    expect(WaveScript::query()->count())->toBe(0);
})->with(['absent' => [[]], 'empty' => [['concept' => '']], 'null' => [['concept' => null]]]);

it('a script is added with a concept of any status, and the Brief says title, status, angle, hook and primary message', function (ConceptStatus $status): void {
    $w = SF::world();
    [$slot] = SF::slot($w);
    $concept = SF::concept($slot);
    $concept->forceFill(['status' => $status])->save();

    $res = S::call($w['staff'], 'POST', SF::url($w), ['slot' => $slot->ulid, 'concept' => $concept->ulid])->assertCreated();
    expect($res->json('data.brief.concept'))->toBe([
        'id' => $concept->ulid, 'number' => $concept->position, 'title' => $concept->title, 'status' => $status->value, 'angle' => $concept->angle,
        'hook' => $concept->hook, 'primary_message' => $concept->primary_message, 'with_client' => false,
    ])->and(WaveScript::query()->sole()->concept_id)->toBe($concept->id)
        ->and(F::meta('wave_script.created', 'concept'))->toBe($concept->ulid);
})->with(ConceptStatus::cases());

it('a concept of another market, wave or agency is refused in the same words, on adding and on changing', function (): void {
    $w = conceptScriptWorld();
    $other = WaveConcept::factory()->create();   // its own agency, wave and market
    expect($other->agency_id)->not->toBe($w['agency']->id)->and(Agency::query()->whereKey($other->agency_id)->exists())->toBeTrue();
    $sameAgency = WaveConcept::factory()->create(['persona_id' => WavePersona::factory()->create(['wave_id' => Wave::factory()->create(['agency_id' => $w['agency']->id, 'brand_id' => $w['brand']->id])->id])->id]);
    $wrong = ['market' => SF::concept(SF::slot($w, 'RO')[0])->ulid, 'wave' => $sameAgency->ulid, 'agency' => $other->ulid, 'nothing' => '01JZZZZZZZZZZZZZZZZZZZZZZZ'];

    $titles = [];
    foreach ($wrong as $ulid) {
        $a = S::call($w['admin'], 'POST', SF::url($w), ['slot' => $w['slot']->ulid, 'concept' => $ulid])->assertStatus(422);
        $b = S::call($w['admin'], 'PUT', SF::url($w, "{$w['script']->ulid}/brief"), ['concept' => $ulid, 'revision' => 1])->assertStatus(422);
        $titles[] = [$a->json('errors.0.code'), $a->json('errors.0.title'), $b->json('errors.0.code'), $b->json('errors.0.title')];
    }
    expect(array_unique($titles, SORT_REGULAR))->toHaveCount(1)->and($titles[0][0])->toBe('wave_script.concept_invalid')
        ->and(WaveScript::query()->count())->toBe(1)->and($w['script']->refresh()->concept_id)->toBe($w['one']->id)
        // the positive control: one of its own market is taken
        ->and(S::call($w['admin'], 'PUT', SF::url($w, "{$w['script']->ulid}/brief"), ['concept' => $w['two']->ulid, 'revision' => 1])->assertOk()->json('data.brief.concept.id'))->toBe($w['two']->ulid);
});

it('another concept is taken only while the script is a Draft; saying the same one again is no change', function (ScriptStatus $status): void {
    $w = conceptScriptWorld(['status' => $status]);
    $url = SF::url($w, "{$w['script']->ulid}/brief");

    S::call($w['staff'], 'PUT', $url, ['concept' => $w['one']->ulid, 'revision' => 1])->assertOk();
    expect($w['script']->refresh()->brief_revision)->toBe(1);

    $res = S::call($w['staff'], 'PUT', $url, ['concept' => $w['two']->ulid, 'revision' => 1]);
    if ($status === ScriptStatus::Draft) {
        $res->assertOk()->assertJsonPath('data.brief.concept.title', 'The other idea');
        expect(F::meta('wave_script.updated', 'fields'))->toBe(['concept'])->and(F::meta('wave_script.updated', 'concept'))->toBe($w['two']->ulid);
    } else {
        $res->assertStatus(409)->assertJsonPath('errors.0.code', 'wave_script.concept_locked');
        expect($w['script']->refresh()->concept_id)->toBe($w['one']->id);
    }
})->with(ScriptStatus::cases());

it('a script from before concepts: readable, editable, its FIRST concept taken in any status; it cannot be cleared again', function (ScriptStatus $status): void {
    $w = conceptScriptWorld(['concept_id' => null, 'status' => $status]);
    $url = SF::url($w, "{$w['script']->ulid}/brief");

    expect(S::call($w['staff'], 'GET', SF::url($w, $w['script']->ulid))->assertOk()->json('data.brief'))->toHaveKey('concept', null);
    S::call($w['staff'], 'PUT', $url, ['setting' => 'A kitchen', 'revision' => 1])->assertOk()->assertJsonPath('data.brief.setting', 'A kitchen');
    S::call($w['staff'], 'PUT', $url, ['concept' => $w['two']->ulid, 'revision' => 2])->assertOk()->assertJsonPath('data.brief.concept.id', $w['two']->ulid);
    S::call($w['staff'], 'PUT', $url, ['concept' => null, 'revision' => 3])->assertStatus(422)->assertJsonPath('errors.0.code', 'wave_script.concept_required');
    expect($w['script']->refresh()->concept_id)->toBe($w['two']->id);
})->with(ScriptStatus::cases());

it('two people at the same revision: the second gets the conflict, with the concept that stands now', function (): void {
    $w = conceptScriptWorld();
    $url = SF::url($w, "{$w['script']->ulid}/brief");
    S::call($w['staff'], 'PUT', $url, ['concept' => $w['two']->ulid, 'revision' => 1])->assertOk();

    $third = WaveConcept::factory()->create(['persona_id' => $w['one']->persona_id]);
    S::call($w['manager'], 'PUT', $url, ['concept' => $third->ulid, 'revision' => 1])->assertStatus(409)
        ->assertJsonPath('errors.0.code', 'wave_script.conflict')->assertJsonPath('errors.0.meta.block', 'brief')->assertJsonPath('errors.0.meta.current.concept.id', $w['two']->ulid);
    expect($w['script']->refresh()->concept_id)->toBe($w['two']->id);
});

it('without a concept nothing is sent to the client, from any status; with one it is', function (ScriptStatus $status): void {
    $w = conceptScriptWorld(['concept_id' => null, 'status' => $status]);
    $send = fn () => S::call($w['staff'], 'POST', SF::url($w, "{$w['script']->ulid}/versions"));

    $send()->assertStatus(422)->assertJsonPath('errors.0.code', 'wave_script.concept_required');
    expect(WaveScriptVersion::query()->count())->toBe(0)->and($w['script']->refresh()->status)->toBe($status);

    S::call($w['staff'], 'PUT', SF::url($w, "{$w['script']->ulid}/brief"), ['concept' => $w['one']->ulid, 'revision' => 1])->assertOk();
    $send()->assertSuccessful();
    expect(WaveScriptVersion::query()->count())->toBe(1);
})->with(ScriptStatus::cases());

it('a sent version keeps the concept as it was: later edits, and another concept, change nothing in it; it sits beside the brief', function (): void {
    $w = conceptScriptWorld();
    $url = SF::url($w, "{$w['script']->ulid}/versions");
    S::call($w['staff'], 'POST', $url)->assertSuccessful();
    $was = ['id' => $w['one']->ulid, 'title' => $w['one']->title, 'angle' => $w['one']->angle, 'format_visual' => $w['one']->format_visual];

    $w['one']->forceFill(['title' => 'Renamed since', 'angle' => 'Changed since'])->save();
    DB::table('wave_scripts')->where('id', $w['script']->id)->update(['status' => 'draft']);
    S::call($w['staff'], 'PUT', SF::url($w, "{$w['script']->ulid}/brief"), ['concept' => $w['two']->ulid, 'revision' => 1])->assertOk();
    S::call($w['staff'], 'POST', $url)->assertSuccessful();

    [$v1, $v2] = WaveScriptVersion::query()->orderBy('number')->get()->all();
    expect($v1->content['concept'])->toEqual($was)->and($v2->content['concept']['id'])->toBe($w['two']->ulid)
        ->and($v1->content['brief'])->not->toHaveKey('concept')->and($v1->content['brief'])->toHaveKey('persona')
        ->and(S::call($w['staff'], 'GET', "{$url}/1")->assertOk()->json('data.snapshot.concept'))->toEqual($was);
});

it('a concept that scripts name is not deleted, by anyone; archived scripts count; its pictures stay; with no script left it goes', function (): void {
    $w = conceptScriptWorld();
    $ulid = $w['one']->ulid;
    C::upload($w, $ulid, C::png())->assertSuccessful();
    SF::rearm();
    $image = WaveConceptImage::query()->where('concept_id', $w['one']->id)->sole();
    Storage::disk('media')->assertExists($image->storage_key);
    $second = SF::script($w['slot'], ['concept_id' => $w['one']->id]);
    S::call($w['admin'], 'POST', SF::url($w, "{$second->ulid}/archive"))->assertOk();
    $delete = fn () => S::call($w['admin'], 'DELETE', S::u($w, "concepts/{$ulid}"));

    $delete()->assertStatus(422)->assertJsonPath('errors.0.code', 'concept.in_use_by_scripts')->assertJsonPath('errors.0.meta.count', 2);
    expect(WaveConcept::query()->whereKey($w['one']->id)->exists())->toBeTrue();
    Storage::disk('media')->assertExists($image->storage_key);

    S::call($w['admin'], 'PUT', SF::url($w, "{$w['script']->ulid}/brief"), ['concept' => $w['two']->ulid, 'revision' => 1])->assertOk();
    $delete()->assertStatus(422)->assertJsonPath('errors.0.meta.count', 1)->assertJsonPath('errors.0.title', '1 script uses this concept (archived scripts count too). Give them another concept, or delete them first.');
    S::call($w['admin'], 'DELETE', SF::url($w, "archived/{$second->ulid}"))->assertOk();
    $delete()->assertSuccessful();
    expect(WaveConcept::query()->whereKey($w['one']->id)->exists())->toBeFalse();
    Storage::disk('media')->assertMissing($image->storage_key);
});

it('no gate: with no concept in the market the Scripts step opens, and no step is locked', function (): void {
    $w = SF::world();
    SF::slot($w);
    expect(WaveConcept::query()->count())->toBe(0);
    S::call($w['staff'], 'GET', SF::url($w).'?market='.$w['mk']['SK'])->assertOk()->assertJsonCount(1, 'data.rail.creators')->assertJsonPath('data.rail.concepts', 0);
    WaveConcept::factory()->create();   // another agency's
    SF::concept(SF::slot($w, 'RO')[0]);   // another market's
    S::call($w['staff'], 'GET', SF::url($w).'?market='.$w['mk']['SK'])->assertOk()->assertJsonPath('data.rail.concepts', 0);
    S::call($w['staff'], 'GET', SF::url($w).'?market='.$w['mk']['RO'])->assertOk()->assertJsonPath('data.rail.concepts', 1);
    S::call($w['staff'], 'GET', S::u($w, 'concepts').'?market='.$w['mk']['SK'])->assertOk();
});

it('the creator is given "The idea": title, angle and format/visual as sent, and nothing else of the concept', function (): void {
    $w = Pl62Fixtures::ready();
    $slot = $w['slot'];
    $concept = SF::concept($slot);
    $concept->forceFill([
        'title' => 'SHOWN_TITLE', 'angle' => 'SHOWN_ANGLE', 'format_visual' => 'SHOWN_FORMAT', 'hypothesis' => 'CANARY_HYPOTHESIS', 'funnel_stage' => 'mofu', 'funnel_note' => 'CANARY_FUNNEL_NOTE',
        'product' => 'CANARY_PRODUCT', 'hook' => 'CANARY_CONCEPT_HOOK', 'primary_message' => 'CANARY_MESSAGE', 'key_points' => ['CANARY_POINT'], 'payoff' => 'CANARY_PAYOFF', 'cta' => 'CANARY_CTA',
    ])->save();
    C::upload($w, $concept->ulid, C::png(), name: 'CANARY_PICTURE.png')->assertSuccessful();
    Pl62Fixtures::allFlags();
    C::decide($w, $concept->ulid, 'changes_requested', $w['admin']);
    $picture = WaveConceptImage::query()->where('concept_id', $concept->id)->sole()->ulid;
    expect(DB::table('wave_client_comments')->where('concept_id', $concept->id)->value('body'))->toContain('Make the hook shorter');

    Pl62Fixtures::newApprovedVersion($w, $w['script'], 'The words the creator says');
    Pl62Fixtures::as($w['admin'])->postJson(Pl62Fixtures::url($w, $w['slot']), [])->assertCreated();
    $res = Pl62Fixtures::as($w['creator']->user)->getJson("/api/v1/creators/me/assignments/{$w['assignment']->ulid}/brief")->assertOk();

    expect($res->json('data.scripts.0.idea'))->toBe(['title' => 'SHOWN_TITLE', 'angle' => 'SHOWN_ANGLE', 'format_visual' => 'SHOWN_FORMAT']);
    $body = (string) $res->getContent();
    foreach (['CANARY_HYPOTHESIS', 'mofu', 'CANARY_FUNNEL_NOTE', 'CANARY_PRODUCT', 'CANARY_CONCEPT_HOOK', 'CANARY_MESSAGE', 'CANARY_POINT', 'CANARY_PAYOFF', 'CANARY_CTA', 'Make the hook shorter', 'CANARY_PICTURE', $picture, $concept->ulid] as $never) {
        expect(str_contains($body, $never))->toBeFalse($never);
    }
});

it('a version sent before concepts gives the creator no idea, and the brief still opens', function (): void {
    $w = Pl62Fixtures::ready();
    foreach (WaveScriptVersion::query()->get() as $v) {
        DB::table('wave_script_versions')->where('id', $v->id)->update(['content' => json_encode(array_diff_key($v->content, ['concept' => 1]))]);
    }
    Pl62Fixtures::as($w['admin'])->postJson(Pl62Fixtures::url($w, $w['slot']), [])->assertCreated();
    expect(Pl62Fixtures::as($w['creator']->user)->getJson("/api/v1/creators/me/assignments/{$w['assignment']->ulid}/brief")->assertOk()->json('data.scripts.0'))->toHaveKey('idea', null);
});

it('an APPROVED script from before concepts gets its first one: the approval stays, the approved version is not touched, the brief is sent as approved', function (bool $sentBefore): void {
    $w = Pl62Fixtures::ready();
    $script = $w['script'];
    // As on staging before the deploy: no concept on the script, none in the version the client approved.
    $version = WaveScriptVersion::query()->where('script_id', $script->id)->sole();
    DB::table('wave_script_versions')->where('id', $version->id)->update(['content' => json_encode(array_diff_key($version->content, ['concept' => 1]))]);
    DB::table('wave_scripts')->where('id', $script->id)->update(['concept_id' => null]);
    $concept = SF::concept($w['slot']);
    $send = fn () => Pl62Fixtures::as($w['admin'])->postJson(Pl62Fixtures::url($w, $w['slot']), []);
    if ($sentBefore) {
        $send()->assertCreated();
    }
    $versions = fn (): array => DB::table('wave_script_versions')->where('script_id', $script->id)->get()->map(fn ($r): array => (array) $r)->all();
    $answers = fn (): array => DB::table('wave_client_answers')->orderBy('id')->get()->map(fn ($r): array => (array) $r)->all();
    [$versionsBefore, $answersBefore] = [$versions(), $answers()];
    expect($versionsBefore)->toHaveCount(1)->and($answersBefore)->not->toBeEmpty();
    $read = function () use ($w, $script): array {
        Pl62Fixtures::allFlags();

        return S::call($w['admin'], 'GET', SF::url($w, $script->ulid))->assertOk()->json('data');
    };
    expect($read())->toMatchArray(['status' => 'approved'])->and($read()['review'])->toMatchArray(['approved_version' => 1, 'edited_since_version' => false]);

    S::call($w['admin'], 'PUT', SF::url($w, "{$script->ulid}/brief"), ['concept' => $concept->ulid, 'revision' => $read()['brief']['revision']])->assertOk();

    // 1 the approval stays; 2 the approved version is the same row, byte for byte, and no other was made; "edited since" may show
    expect($read()['status'])->toBe('approved')->and($read()['brief']['concept']['id'])->toBe($concept->ulid)
        ->and($read()['review'])->toMatchArray(['approved_version' => 1, 'latest_version' => 1, 'versions' => 1, 'edited_since_version' => true])
        ->and($answers())->toBe($answersBefore)->and($versions())->toBe($versionsBefore);

    // 3 the brief is sent as the client approved it, so without "The idea". One that was sent already stands: there is nothing new in it
    //   to send, until the client approves a newer version, which goes out as always and brings "The idea".
    if (! $sentBefore) {
        $send()->assertCreated();
    } else {
        Pl62Fixtures::as($w['admin'])->postJson(Pl62Fixtures::url($w, $w['slot'], '/update'), [])->assertStatus(409)->assertJsonPath('errors.0.code', HandoffRefused::NO_UPDATE_PENDING);
    }
    $brief = fn () => Pl62Fixtures::as($w['creator']->user)->getJson("/api/v1/creators/me/assignments/{$w['assignment']->ulid}/brief")->assertOk();
    expect($brief()->json('data.scripts'))->toHaveCount(1)->and($brief()->json('data.scripts.0'))->toHaveKey('idea', null)
        ->and((string) $brief()->getContent())->toContain('Hello there');

    Pl62Fixtures::newApprovedVersion($w, $script->refresh(), 'Newer words');
    Pl62Fixtures::as($w['admin'])->postJson(Pl62Fixtures::url($w, $w['slot'], '/update'), [])->assertSuccessful();
    expect($brief()->json('data.scripts.0.idea.title'))->toBe($concept->title)->and((string) $brief()->getContent())->toContain('Newer words');
})->with(['the brief not sent yet' => [false], 'the brief sent already' => [true]]);
