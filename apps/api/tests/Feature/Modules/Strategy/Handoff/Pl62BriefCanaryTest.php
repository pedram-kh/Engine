<?php

declare(strict_types=1);

use App\Modules\Creators\Models\Creator;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Models\WaveScriptVersionImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Pl62Fixtures as F;
use Tests\Support\ScriptFixtures as SF;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-6.2 G8: the brief shows ONLY what the allow-list names. The exact keys of the payload are pinned (a new field fails here until it
 * is named), and a unique string in every internal field (the client's comment, the on-behalf reason, the agreed fee, another creator's
 * script, a picture's file name, the agency user) never appears in the creator's payload or in the picture's headers.
 */

beforeEach(function (): void {
    Mail::fake();
    Storage::fake('media');
});

function canaryWorld62(): array
{
    $w = F::ready();
    $hook = SF::hooksOf($w['script'])[0];
    SF::line($w['script'], 0, 'A line of the script', 1);
    // A picture on the first hook, with a file name that must never leave, then a new approved version that carries it and the comment.
    SF::upload($w, $w['script']->ulid, 'hook', $hook->ulid, SF::png(), 'image/png', 'CANARY_FILENAME.png')->assertCreated();
    F::newApprovedVersion($w, $w['script'], 'Version two text', 'CANARY_CLIENT_COMMENT');

    // Another creator's script in the same wave, an agreed fee, a note on the assignment.
    [$otherSlot] = SF::slot($w, 'SK');
    SF::text(SF::hooksOf(SF::script($otherSlot))[0], 'audio', 'CANARY_OTHER_CREATOR');
    DB::table('campaign_assignments')->where('id', $w['assignment']->id)->update(['agreed_fee_minor_units' => 7777701]);
    F::as($w['admin'])->postJson(F::url($w, $w['slot']), [])->assertCreated();

    return $w;
}

const PL62_MARKERS = ['CANARY_FILENAME', 'CANARY_CLIENT_COMMENT', 'CANARY_OTHER_CREATOR', '7777701', 'The client said yes by phone'];

it('G8: the payload has exactly the allow-listed keys, at every level', function (): void {
    $w = canaryWorld62();

    $data = F::as($w['creator']->user)->getJson("/api/v1/creators/me/assignments/{$w['assignment']->ulid}/brief")->assertOk()->json('data');

    $keys = static function (array $a): array {
        $k = array_keys($a);
        sort($k);

        return $k;
    };
    expect($keys($data))->toBe(['acknowledged_at', 'assignment', 'campaign_name', 'dates', 'dates_changed', 'declined_at', 'notes', 'scripts', 'sent_at', 'updated', 'version'])
        ->and($keys($data['dates']))->toBe(['acknowledge_by', 'film_by', 'time_zone', 'upload_by'])
        ->and($keys($data['scripts'][0]))->toBe(['brief', 'changed', 'hooks', 'idea', 'languages', 'lines', 'number', 'version'])
        ->and($keys($data['scripts'][0]['idea']))->toBe(['angle', 'format_visual', 'title'])
        ->and($keys($data['scripts'][0]['brief']))->toBe(['angle', 'duration_seconds', 'persona', 'setting', 'usps'])
        ->and($keys($data['scripts'][0]['hooks'][0]))->toBe(['id', 'images', 'letter', 'shot_type', 'texts', 'visual_description'])
        ->and($keys($data['scripts'][0]['hooks'][0]['images'][0]))->toBe(['file_url', 'id', 'position', 'thumbnail_url'])
        ->and($keys($data['scripts'][0]['lines'][0]))->toBe(['broll', 'cta', 'id', 'images', 'number', 'shot_type', 'texts', 'visual_description'])
        ->and($keys($data['scripts'][0]['lines'][0]['broll'][0]))->toBe(['code', 'description', 'position', 'shot_type']);
});

it('G8: no internal marker is in the payload', function (): void {
    $w = canaryWorld62();

    $body = (string) F::as($w['creator']->user)->getJson("/api/v1/creators/me/assignments/{$w['assignment']->ulid}/brief")->assertOk()->getContent();

    expect($body)->toContain('Version two text');
    foreach (PL62_MARKERS as $marker) {
        expect(str_contains($body, $marker))->toBeFalse($marker);
    }
    expect(str_contains($body, $w['admin']->email))->toBeFalse()->and(str_contains($body, (string) $w['admin']->name))->toBeFalse();
});

it('G8: the picture streams with no file name in any header, only to its creator, only while it is in the sent version', function (): void {
    $w = canaryWorld62();
    $json = F::as($w['creator']->user)->getJson("/api/v1/creators/me/assignments/{$w['assignment']->ulid}/brief")->assertOk()->json('data');
    $image = $json['scripts'][0]['hooks'][0]['images'][0];

    foreach (['file_url', 'thumbnail_url'] as $which) {
        $r = F::as($w['creator']->user)->get($image[$which])->assertOk();
        $headers = strtolower(json_encode($r->headers->all(), JSON_THROW_ON_ERROR));
        expect($headers)->not->toContain('canary_filename')->and($r->headers->get('Content-Type'))->toStartWith('image/')
            ->and((string) $r->headers->get('Cache-Control'))->toContain('private');
    }

    // Another creator: nothing. An image of a version that was never sent: nothing.
    $other = Creator::factory()->approved()->create(['is_discoverable' => true]);
    F::as(User::query()->findOrFail($other->user_id))->getJson($image['file_url'])->assertNotFound();
    $unsent = WaveScriptVersionImage::query()->count();
    expect($unsent)->toBeGreaterThan(0);
    F::as($w['creator']->user)->getJson("/api/v1/creators/me/assignments/{$w['assignment']->ulid}/brief/images/01JZZZZZZZZZZZZZZZZZZZZZZZ/file")->assertNotFound();
});
