<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Services;

use App\Modules\Strategy\Enums\ScriptStatus;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Strategy\Models\WaveScriptDecision;
use App\Modules\Strategy\Models\WaveScriptVersion;

/**
 * What the versions of scripts say, read in ONE grouped query for any number of scripts (PL-3.3). `edited_since_version` is
 * "the script's `revision` differs from the `script_revision` stored on its LATEST version" (undoing an edit does not clear it:
 * the revision moved). Editing never changes a status; this is only a flag the screens show ("approved version 2, edited since").
 */
final class ScriptVersionRules
{
    /**
     * @param  list<int>  $scriptIds
     * @return array<int, array{latest: int, latest_revision: int, count: int}> by script id; scripts with no version are absent
     */
    public static function latestOf(array $scriptIds): array
    {
        if ($scriptIds === []) {
            return [];
        }
        $out = [];
        foreach (WaveScriptVersion::query()->whereIn('script_id', $scriptIds)->orderBy('number')->get(['script_id', 'number', 'script_revision']) as $v) {
            $out[$v->script_id] = ['latest' => $v->number, 'latest_revision' => $v->script_revision, 'count' => ($out[$v->script_id]['count'] ?? 0) + 1];
        }

        return $out;
    }

    /**
     * The review summary of one script: its latest version, whether it was edited since, and (while Approved) the version that
     * carries the newest approved decision ("approved version N").
     *
     * @param  array<int, array{latest: int, latest_revision: int, count: int}>  $latestOf
     * @return array{latest_version: int|null, edited_since_version: bool, versions: int, approved_version: int|null}
     */
    public static function summary(WaveScript $script, array $latestOf, ?int $approvedVersion = null): array
    {
        $latest = $latestOf[$script->id] ?? null;

        return [
            'latest_version' => $latest['latest'] ?? null,
            'edited_since_version' => $latest !== null && $latest['latest_revision'] !== $script->revision,
            'versions' => $latest['count'] ?? 0,
            'approved_version' => $script->status === ScriptStatus::Approved ? $approvedVersion : null,
        ];
    }

    /**
     * The version number that carries the newest approved decision of each script (null when none), for the scripts given.
     *
     * @param  list<int>  $scriptIds
     * @return array<int, int> script id => version number
     */
    public static function approvedVersions(array $scriptIds): array
    {
        if ($scriptIds === []) {
            return [];
        }
        $numbers = WaveScriptVersion::query()->whereIn('script_id', $scriptIds)->pluck('number', 'id')->all();
        $out = [];
        foreach (WaveScriptDecision::query()->whereIn('script_id', $scriptIds)->where('status', 'approved')->orderBy('id')->get(['script_id', 'version_id']) as $d) {
            $out[$d->script_id] = (int) ($numbers[$d->version_id] ?? 0);
        }

        return $out;
    }

    /** PL-3.4 and PL-6 read this: while the script is Approved, the version that carries the newest approved decision; else none. */
    public static function approvedVersion(WaveScript $script): ?WaveScriptVersion
    {
        if ($script->status !== ScriptStatus::Approved) {
            return null;
        }
        $decision = WaveScriptDecision::query()->where('script_id', $script->id)->where('status', 'approved')->orderByDesc('id')->first();

        return $decision === null ? null : WaveScriptVersion::query()->whereKey($decision->version_id)->first();
    }
}
