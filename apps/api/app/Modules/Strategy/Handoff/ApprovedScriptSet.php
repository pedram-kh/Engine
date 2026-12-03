<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Handoff;

use App\Modules\Strategy\Enums\ScriptStatus;
use App\Modules\Strategy\Models\HandoffBrief;
use App\Modules\Strategy\Models\HandoffBriefVersionScript;
use App\Modules\Strategy\Models\WaveCreator;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Strategy\Models\WaveScriptVersion;
use App\Modules\Strategy\Services\ClientAnswers;
use App\Modules\Strategy\Services\ScriptArchive;

/**
 * PL-6.2: the ONE named read of "the approved frozen version of each live script of one wave creator" (there was only a composition
 * before). A live script is one that is not archived and sits on the slot; it is approved when its status is Approved AND the newest
 * approved answer names a frozen version. Read under the wave lock by the send; read without a lock by the previews.
 */
final class ApprovedScriptSet
{
    /**
     * @return list<array{script: WaveScript, version: WaveScriptVersion|null}> ordered by script number; `version` is null while the script is not approved
     */
    public static function of(WaveCreator $slot): array
    {
        $scripts = ScriptArchive::liveOf($slot)->sortBy('number')->values();
        if ($scripts->isEmpty()) {
            return [];
        }
        $ids = array_values($scripts->pluck('id')->map(static fn ($id): int => (int) $id)->all());
        $versionIds = ClientAnswers::scriptApprovedVersionIds($ids);
        $versions = WaveScriptVersion::query()->whereIn('id', array_values($versionIds))->get()->keyBy('id');

        $out = [];
        foreach ($scripts as $script) {
            $version = $script->status === ScriptStatus::Approved ? $versions->get($versionIds[$script->id] ?? 0) : null;
            $out[] = ['script' => $script, 'version' => $version];
        }

        return $out;
    }

    /** @param list<array{script: WaveScript, version: WaveScriptVersion|null}> $set */
    public static function allApproved(array $set): bool
    {
        if ($set === []) {
            return false;
        }
        foreach ($set as $row) {
            if ($row['version'] === null) {
                return false;
            }
        }

        return true;
    }

    /**
     * script id => script version id, as the brief last sent them (the newest brief version).
     *
     * @return array<int, int>
     */
    public static function sentIds(HandoffBrief $brief): array
    {
        $version = $brief->versions()->where('number', $brief->current_version)->first();
        if ($version === null) {
            return [];
        }

        return HandoffBriefVersionScript::query()->where('version_id', $version->id)->pluck('script_version_id', 'script_id')->map(static fn ($v): int => (int) $v)->all();
    }

    /**
     * The languages of the market that have no text in a frozen version, and whether it has text in any language at all.
     *
     * @return array{missing: list<string>, has_text: bool}
     */
    public static function languageGaps(WaveScriptVersion $version): array
    {
        $content = $version->content;
        $languages = array_values(array_filter((array) ($content['languages'] ?? []), 'is_string'));
        $present = [];
        foreach ((array) ($content['hooks'] ?? []) as $hook) {
            foreach ((array) ($hook['texts'] ?? []) as $byLanguage) {
                foreach (array_keys((array) $byLanguage) as $language) {
                    $present[(string) $language] = true;
                }
            }
        }
        foreach ((array) ($content['lines'] ?? []) as $line) {
            foreach (array_keys((array) ($line['texts'] ?? [])) as $language) {
                $present[(string) $language] = true;
            }
        }

        return [
            'missing' => array_values(array_filter($languages, static fn (string $l): bool => ! isset($present[$l]))),
            'has_text' => $present !== [],
        ];
    }
}
