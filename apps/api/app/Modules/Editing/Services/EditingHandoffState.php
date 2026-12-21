<?php

declare(strict_types=1);

namespace App\Modules\Editing\Services;

use App\Modules\Editing\Features\EditingEnabled;
use App\Modules\Editing\Models\EditingJob;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Models\WaveScript;

/**
 * Staging walk C10: after the footage is approved, where each script's editing job is, for the agency's creator card and its script page.
 * One word per job:
 *
 *   `held` (it waits for the agency to release it or assign an editor: staging walk, part 4), `pool` (any editor may claim it), `with_editor` (an editor has it, changes included), `in_review` and `approved` (the agency's review),
 *   `on_hold` (it waits for a re-filmed clip).
 *
 * A job whose script left the brief is not shown. Two queries for a whole wave and one for the names; nothing is read with `editing_enabled`
 * off. For the agency's team only: it holds an editor's name.
 */
final class EditingHandoffState
{
    /**
     * @param  list<int>  $briefIds
     * @return array<int, list<array{job: string, script: string, script_number: int, state: string, editor: string|null}>> by brief id
     */
    public static function forBriefs(array $briefIds): array
    {
        if ($briefIds === [] || ! EditingEnabled::active()) {
            return [];
        }
        $jobs = EditingJob::query()->withoutGlobalScopes()->whereIn('brief_id', $briefIds)->whereNull('script_removed_at')->get();
        if ($jobs->isEmpty()) {
            return [];
        }
        $scripts = WaveScript::query()->withoutGlobalScopes()->whereIn('id', $jobs->pluck('script_id')->all())->get(['id', 'ulid', 'number'])->keyBy('id');
        $names = User::query()->whereIn('id', $jobs->pluck('editor_user_id')->filter()->unique()->all())->pluck('name', 'id');
        $out = [];
        foreach ($jobs->sortBy(static fn (EditingJob $j): int => (int) $scripts->get($j->script_id)?->number) as $job) {
            $script = $scripts->get($job->script_id);
            if ($script === null) {
                continue;
            }
            $out[$job->brief_id][] = [
                'job' => $job->ulid, 'script' => $script->ulid, 'script_number' => $script->number, 'state' => self::word($job),
                'editor' => $job->editor_user_id === null ? null : ($names[$job->editor_user_id] ?? null),
            ];
        }

        return $out;
    }

    private static function word(EditingJob $job): string
    {
        return match (true) {
            EditingJobs::inPool($job) => 'pool',
            in_array($job->state, [EditingJob::ON_HOLD, EditingJob::IN_REVIEW, EditingJob::APPROVED], true) => $job->state,
            EditingJobs::isHeld($job) => 'held',
            default => 'with_editor',
        };
    }
}
