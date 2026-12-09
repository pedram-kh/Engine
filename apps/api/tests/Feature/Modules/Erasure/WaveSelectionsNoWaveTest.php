<?php

declare(strict_types=1);

use App\Modules\Erasure\Execution\ErasureEngine;
use App\Modules\Erasure\Selection\DryRun;
use App\Modules\Erasure\Subject\SubjectSet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ErasureGraph;
use Tests\Support\TableFingerprints;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * Tech-debt row 76 (PL-4.1 S0b). The three PL-3 erasure selections run in every creator erasure. For a creator who is in no
 * wave they must select zero rows and write nothing to a PL table, and another creator's rows must not move.
 */

const WAVE_SELECTION_IDS = ['wave_creator_decisions.free_text', 'wave_script_decisions.free_text', 'wave_strategy_notes.script_body'];

const PL_WAVE_TABLES = ['wave_creators', 'wave_creator_decisions', 'wave_scripts', 'wave_script_versions', 'wave_script_decisions', 'wave_strategy_notes'];

/** Make creator A a real creator in no wave: delete every wave row that belongs to A's slot, children first. */
function removeCreatorFromEveryWave(int $creatorId): void
{
    $slots = DB::table('wave_creators')->where('creator_id', $creatorId)->pluck('id')->all();
    $scripts = DB::table('wave_scripts')->whereIn('wave_creator_id', $slots)->pluck('id')->all();
    $versions = DB::table('wave_script_versions')->whereIn('script_id', $scripts)->pluck('id')->all();

    // PL-6.2: the hand-off rows hang on the slot and its scripts, so they go first.
    $briefs = DB::table('handoff_briefs')->whereIn('wave_creator_id', $slots)->pluck('id')->all();
    $briefVersions = DB::table('handoff_brief_versions')->whereIn('brief_id', $briefs)->pluck('id')->all();
    DB::table('handoff_brief_version_scripts')->whereIn('version_id', $briefVersions)->delete();
    DB::table('handoff_brief_versions')->whereIn('id', $briefVersions)->delete();
    DB::table('handoff_brief_reminders')->whereIn('brief_id', $briefs)->delete();
    // PL-6.3: the footage hangs on the brief and on the scripts: clips, then slots, then submissions.
    $footageSubs = DB::table('footage_submissions')->whereIn('brief_id', $briefs)->pluck('id')->all();
    $footageSlots = DB::table('footage_slots')->whereIn('submission_id', $footageSubs)->pluck('id')->all();
    DB::table('footage_slots')->whereIn('id', $footageSlots)->update(['current_clip_id' => null]);
    DB::table('footage_extras')->whereIn('submission_id', $footageSubs)->delete();   // PL-6X.1: the extras hang on the submission
    DB::table('footage_clips')->whereIn('slot_id', $footageSlots)->delete();
    DB::table('footage_slots')->whereIn('id', $footageSlots)->delete();
    DB::table('footage_submissions')->whereIn('id', $footageSubs)->delete();
    // PL-7.2: the editing job (and its ads and versions) hangs on the brief and the script version.
    $jobs = DB::table('editing_jobs')->whereIn('brief_id', $briefs)->pluck('id')->all();
    // PL-7.3: comments, decisions and rounds hang on the job's versions, ads and the job.
    DB::table('editing_comments')->whereIn('job_id', $jobs)->delete();
    DB::table('editing_ad_decisions')->whereIn('job_id', $jobs)->delete();
    DB::table('editing_rounds')->whereIn('job_id', $jobs)->delete();
    DB::table('editing_ads')->whereIn('job_id', $jobs)->update(['current_version_id' => null]);
    DB::table('editing_ad_versions')->whereIn('job_id', $jobs)->delete();
    DB::table('editing_ads')->whereIn('job_id', $jobs)->delete();
    DB::table('editing_jobs')->whereIn('id', $jobs)->delete();
    DB::table('handoff_briefs')->whereIn('id', $briefs)->delete();

    DB::table('wave_script_decisions')->whereIn('version_id', $versions)->delete();
    DB::table('wave_strategy_notes')->whereIn('script_id', $scripts)->delete();
    DB::table('wave_script_versions')->whereIn('id', $versions)->delete();
    DB::table('wave_scripts')->whereIn('id', $scripts)->delete();
    DB::table('wave_creator_decisions')->whereIn('wave_creator_id', $slots)->delete();
    DB::table('wave_creators')->whereIn('id', $slots)->delete();
}

/** @return array<string, array<int, array<string, mixed>>> */
function plTableRows(): array
{
    $out = [];
    foreach (PL_WAVE_TABLES as $table) {
        $out[$table] = DB::table($table)->orderBy('id')->get()->map(fn ($r): array => (array) $r)->all();
    }

    return $out;
}

it('a creator in no wave: the three selections count zero, the engine changes no PL row, and B is untouched', function (): void {
    $a = ErasureGraph::seedSubject('a');
    ErasureGraph::seedSubject('b');
    removeCreatorFromEveryWave($a->creator->id);

    expect(DB::table('wave_creators')->where('creator_id', $a->creator->id)->count())->toBe(0);

    $plBefore = plTableRows();
    $report = (new DryRun)->run(SubjectSet::resolve($a->user));
    foreach (WAVE_SELECTION_IDS as $id) {
        expect($report->counts()[$id] ?? null)->toBe(0, "selection {$id} must count zero for a creator in no wave");
    }

    // The engine issues the guarded UPDATEs; what matters is rows changed. The report must say 0 for each, and no PL row moved.
    $result = (new ErasureEngine)->run(SubjectSet::resolve($a->user));
    foreach (WAVE_SELECTION_IDS as $id) {
        expect($result->counts()[$id] ?? null)->toBe(0, "the engine changed rows for {$id}");
    }

    expect(plTableRows())->toBe($plBefore);
});

it('the fingerprint helper sees a write (so "nothing was written" is a real comparison)', function (): void {
    ErasureGraph::seedSubject('a');
    $before = TableFingerprints::all();
    DB::table('wave_strategy_notes')->update(['body' => 'changed']);

    expect(TableFingerprints::all()['wave_strategy_notes'])->not->toBe($before['wave_strategy_notes']);
});
