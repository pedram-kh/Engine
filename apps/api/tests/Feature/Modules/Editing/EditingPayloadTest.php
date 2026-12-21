<?php

declare(strict_types=1);

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Editing\Models\BrandEditingKitFile;
use App\Modules\Strategy\Models\FootageClip;
use App\Modules\Strategy\Models\FootageExtra;
use App\Modules\Strategy\Models\WaveScriptVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Pl63Fixtures;
use Tests\Support\Pl63Video;
use Tests\Support\Pl71Fixtures as F;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-7.1 step B (d): what an editor gets for a job. The FROZEN script version the brief carries, the CURRENT APPROVED clips of this script
 * with the creator's "what I said" text, her extra files, the brand kit; of the creator the name and the market only. Links are made
 * one batch at a time (at most five), five minutes, as an attachment, only for the job's editor and the team: a pool preview gets none.
 */

/** @return array<string, mixed> an approved world whose first slot carries "said" text and whose script has one extra file */
function pl71Rich(): array
{
    $w = F::sent();
    $slots = Pl63Fixtures::slots($w);
    F::as($w['user'])->putJson(Pl63Fixtures::creatorUrl($w, "/slots/{$slots[0]['id']}/said"), ['text' => 'I said it slower'])->assertOk();
    $script = (string) F::as($w['user'])->getJson(Pl63Fixtures::creatorUrl($w))->assertOk()->json('data.extras.scripts.0.id');
    $bytes = Pl63Video::bytes();
    $start = F::as($w['user'])->postJson(Pl63Fixtures::creatorUrl($w, "/scripts/{$script}/extras"), ['size' => strlen($bytes), 'filename' => 'CANARY_EXTRA_NAME.mp4', 'mime' => 'video/mp4', 'note' => 'A wide shot'])->assertCreated();
    $extra = (string) $start->json('data.extra');
    $w['store']->putPart((string) $w['store']->uploadIdFor(FootageExtra::query()->withoutGlobalScopes()->where('ulid', $extra)->firstOrFail()->object_key), 1, $bytes);
    F::as($w['user'])->postJson(Pl63Fixtures::creatorUrl($w, "/extras/{$extra}/complete"))->assertOk();
    F::submitAndApprove($w);

    return $w + ['job' => F::job($w), 'extra' => $extra];
}

it('the job page: the frozen script version, the approved clips with "what I said", the extras, and of the creator the name and market only', function (): void {
    $w = pl71Rich();
    F::claim($w, $w['job'])->assertOk();
    $d = F::as($w['editor'])->getJson(F::jobUrl($w, $w['job']))->assertOk()->json('data');

    $version = WaveScriptVersion::query()->withoutGlobalScopes()->whereKey($w['job']->script_version_id)->firstOrFail();
    expect($d['script']['version'])->toBe($version->number)->and($d['script']['content'])->toEqual(array_diff_key($version->content, ['concept' => 1]))
        ->and($version->content)->toHaveKey('concept')->and($d['script']['content'])->not->toHaveKey('concept');   // an editor is not given the concept

    $approved = FootageClip::query()->withoutGlobalScopes()->where('status', 'uploaded')->pluck('ulid')->all();
    $files = F::fileIds($d['footage']);
    expect($files)->not->toBeEmpty()->and(array_diff($files, $approved))->toBe([]);
    expect(array_values(array_filter(array_column($d['footage'], 'said_text'))))->toBe(['I said it slower']);
    expect(array_column($d['extras'], 'id'))->toBe([$w['extra']])->and($d['extras'][0]['note'])->toBe('A wide shot');

    expect(array_keys($d['creator']))->toBe(['name', 'market'])
        ->and($d['creator']['name'])->toBe($w['creator']->display_name);
    expect(json_encode($d))->not->toContain('CANARY_EXTRA_NAME');
    expect(json_encode($d))->not->toContain((string) $w['user']->email);
    expect($d['can'])->toMatchArray(['download' => true, 'message' => true, 'claim' => false, 'assign' => false, 'edit_due' => false, 'edit_notes' => false]);
});

it('links: the job\'s editor gets five-minute attachment links named from codes; the audit row holds the file id, never the link', function (): void {
    $w = pl71Rich();
    F::claim($w, $w['job'])->assertOk();
    $d = F::as($w['editor'])->getJson(F::jobUrl($w, $w['job']))->assertOk()->json('data');
    $clip = $d['footage'][0]['files'][0]['id'];

    $links = F::as($w['editor'])->postJson(F::jobUrl($w, $w['job'], '/footage/links'), ['files' => [$clip, $w['extra']]])->assertOk()->json('data');
    expect(array_column($links, 'id'))->toBe([$clip, $w['extra']])
        ->and($links[0]['expires_in'])->toBe(300)
        ->and($links[0]['url'])->toContain('expires=5')->toContain(rawurlencode('attachment; filename="S'))
        ->and($links[1]['url'])->toContain(rawurlencode('-extra-'));
    expect($links[1]['url'])->not->toContain('CANARY_EXTRA_NAME');

    $rows = AuditLog::query()->where('action', 'editing.footage_downloaded')->orderBy('id')->get();
    expect($rows)->toHaveCount(2);
    $list = $rows->all();
    expect(array_keys(F::meta($list[0])))->toBe(['job_id', 'wave_id', 'footage_clip_id'])
        ->and(array_keys(F::meta($list[1])))->toBe(['job_id', 'wave_id', 'footage_extra_id']);
    $stored = (string) json_encode($rows->map(static fn (AuditLog $r): array => $r->getAttributes())->all());
    expect($stored)->not->toContain('store.test');
    expect($stored)->not->toContain('Signature');

    // Six at a time is refused; the team gets links too (control for the pool preview below).
    F::as($w['editor'])->postJson(F::jobUrl($w, $w['job'], '/footage/links'), ['files' => array_fill(0, 6, $clip)])->assertStatus(422);
    F::as($w['staff'])->postJson(F::jobUrl($w, $w['job'], '/footage/links'), ['files' => [$clip]])->assertOk();
});

it('a pool preview: another editor reads the job but gets no kit, no download right and no link; once claimed it is 404 to them', function (): void {
    $w = pl71Rich();
    // The brand HAS a kit file, so "no kit" on the preview is a real refusal (the job's editor sees it below: the control).
    $start = F::as($w['manager'])->postJson(F::url($w, "/brands/{$w['brand']->ulid}/kit/uploads"), ['filename' => 'logo.png', 'size' => 10, 'mime' => 'image/png', 'kind' => 'logo'])->assertCreated();
    $kit = (string) $start->json('data.upload');
    $w['store']->putPart((string) $w['store']->uploadIdFor(BrandEditingKitFile::query()->withoutGlobalScopes()->where('ulid', $kit)->firstOrFail()->object_key), 1, str_repeat('p', 10));
    F::as($w['manager'])->postJson(F::url($w, "/kit/uploads/{$kit}/complete"))->assertOk();

    $d = F::as($w['editor2'])->getJson(F::jobUrl($w, $w['job']))->assertOk()->json('data');
    expect($d['can']['download'])->toBeFalse()->and($d['can']['claim'])->toBeTrue()->and($d['kit'])->toBe([]);
    $clip = $d['footage'][0]['files'][0]['id'];
    F::as($w['editor2'])->postJson(F::jobUrl($w, $w['job'], '/footage/links'), ['files' => [$clip]])->assertNotFound();
    expect(AuditLog::query()->where('action', 'editing.footage_downloaded')->count())->toBe(0);

    F::claim($w, $w['job'])->assertOk();
    expect(array_column(F::as($w['editor'])->getJson(F::jobUrl($w, $w['job']))->assertOk()->json('data.kit'), 'id'))->toBe([$kit]);
    F::as($w['editor2'])->getJson(F::jobUrl($w, $w['job']))->assertNotFound();
    F::as($w['editor'])->postJson(F::jobUrl($w, $w['job'], '/footage/links'), ['files' => [$clip]])->assertOk();
});

it('only CURRENT approved clips: a clip replaced after a re-film is 404; the new one works; another agency\'s clip and a made-up id are 404', function (): void {
    $w = F::approved();
    $first = Pl63Fixtures::reviewFiles($w)[0];
    $old = $first['clip']['id'];
    F::as($w['admin'])->postJson(Pl63Fixtures::agencyUrl($w, "/clips/{$old}/refilm"), ['note' => 'Again.'])->assertOk();
    foreach (Pl63Fixtures::slots($w) as $slot) {
        if ($slot['state'] === 'refilm_asked') {
            Pl63Fixtures::upload($w, $slot['id']);
        }
    }
    F::as($w['user'])->postJson(Pl63Fixtures::creatorUrl($w, '/submit'), ['broll_acknowledged' => true])->assertOk();
    F::approveAll($w);
    F::claim($w, $w['job'])->assertOk();

    $files = F::fileIds(F::as($w['editor'])->getJson(F::jobUrl($w, $w['job']))->assertOk()->json('data.footage'));
    expect($files)->not->toContain($old);
    $url = F::jobUrl($w, $w['job'], '/footage/links');
    F::as($w['editor'])->postJson($url, ['files' => [$old]])->assertNotFound();
    F::as($w['editor'])->postJson($url, ['files' => [$files[0]]])->assertOk();

    $b = F::approved();
    $theirs = F::fileIds(F::as($b['admin'])->getJson(F::jobUrl($b, $b['job']))->assertOk()->json('data.footage'))[0];
    F::as($w['editor'])->postJson($url, ['files' => [$theirs]])->assertNotFound();
    F::as($w['editor'])->postJson($url, ['files' => [strtoupper((string) str()->ulid())]])->assertNotFound();
});
