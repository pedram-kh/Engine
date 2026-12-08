<?php

declare(strict_types=1);

use App\Modules\Editing\Models\EditingJob;
use App\Modules\Editing\Models\EditingJobMessage;
use App\Modules\Erasure\Execution\ErasureEngine;
use App\Modules\Erasure\Subject\SubjectNotErasable;
use App\Modules\Erasure\Subject\SubjectSet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\Pl63Fixtures;
use Tests\Support\Pl71Fixtures as F;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-7.1 step B (i), ruling R2: erasure and the editing rows.
 *  - A CREATOR's erasure keeps the job, its thread, its notes and her approved clips (the finished ad is kept with no time limit); her
 *    name is gone from the job page and her "what I said" text is gone; nothing of hers is in an editing table to wipe.
 *  - An EDITOR or an AGENCY PERSON cannot be erased by the engine (it resolves creator accounts only; agency people leave by a removal
 *    the product does not have yet): the call is refused and nothing changes. What the thread shows when an author's account is gone
 *    is in EditingThreadAndBellsTest ("a former team member").
 */

/** @return array<string, string> a fingerprint of every editing table */
function pl71EditingRows(): array
{
    $out = [];
    foreach (['editing_jobs', 'editing_job_messages', 'wave_editing_settings', 'brand_editing_kit_files'] as $t) {
        $out[$t] = md5((string) json_encode(DB::table($t)->orderBy('id')->get()));
    }

    return $out;
}

it('a creator\'s erasure keeps the job, its thread and notes and the approved clips; her name and her own words are gone', function (): void {
    $w = F::sent();
    $slots = Pl63Fixtures::slots($w);
    F::as($w['user'])->putJson(Pl63Fixtures::creatorUrl($w, "/slots/{$slots[0]['id']}/said"), ['text' => 'CANARY_SAID my street'])->assertOk();
    F::submitAndApprove($w);
    $job = F::job($w);
    F::claim($w, $job)->assertOk();
    F::as($w['staff'])->putJson(F::jobUrl($w, $job, '/notes'), ['notes' => 'Keep it short.', 'revision' => 1])->assertOk();
    F::as($w['editor'])->postJson(F::jobUrl($w, $job, '/messages'), ['body' => 'Which music?', 'request_id' => 'req-er-0001'])->assertOk();
    $before = F::as($w['editor'])->getJson(F::jobUrl($w, $job))->assertOk()->json('data');
    expect($before['creator']['name'])->toBe($w['creator']->display_name)->and(json_encode($before))->toContain('CANARY_SAID');

    (new ErasureEngine)->run(SubjectSet::resolve($w['user']));

    $after = F::as($w['editor'])->getJson(F::jobUrl($w, $job))->assertOk()->json('data');
    expect($after['creator']['name'])->toBeNull()
        ->and($after['creator']['market'])->toBe($before['creator']['market'])
        ->and(json_encode($after))->not->toContain('CANARY_SAID')
        ->and($after['notes'])->toBe('Keep it short.')
        ->and(F::fileIds($after['footage']))->toBe(F::fileIds($before['footage']));
    expect(F::fresh($job)->editor_user_id)->toBe($w['editor']->id)
        ->and(EditingJobMessage::query()->withoutGlobalScopes()->count())->toBe(1)
        ->and(EditingJob::query()->withoutGlobalScopes()->count())->toBe(1);
    F::as($w['editor'])->postJson(F::jobUrl($w, $job, '/footage/links'), ['files' => [$before['footage'][0]['files'][0]['id']]])->assertOk();
});

it('an editor and an agency person are not erasable by the engine: refused, and no editing row changes (a creator is, above)', function (): void {
    $w = F::approved();
    F::claim($w, $w['job'])->assertOk();
    F::as($w['manager'])->postJson(F::jobUrl($w, $w['job'], '/messages'), ['body' => 'Hello', 'request_id' => 'req-er-0002'])->assertOk();
    $rows = pl71EditingRows();
    foreach (['editor', 'manager', 'staff', 'admin'] as $who) {
        expect(fn () => (new ErasureEngine)->run(SubjectSet::resolve($w[$who])))->toThrow(SubjectNotErasable::class);
    }
    expect(pl71EditingRows())->toBe($rows);
});
