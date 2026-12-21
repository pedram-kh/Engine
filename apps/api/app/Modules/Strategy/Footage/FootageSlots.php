<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Footage;

use App\Modules\Strategy\Models\FootageClip;
use App\Modules\Strategy\Models\FootageSlot;
use App\Modules\Strategy\Models\FootageSubmission;
use App\Modules\Strategy\Models\HandoffBrief;
use App\Modules\Strategy\Models\HandoffBriefVersion;
use App\Modules\Strategy\Models\HandoffBriefVersionScript;
use App\Modules\Strategy\Models\WaveScriptVersion;
use Illuminate\Support\Carbon;

/**
 * PL-6.3: one slot per hook, per script line and per B-roll shot of the brief version the creator holds. The list is MATERIALISED
 * (rows) from the frozen script versions of the brief's CURRENT version, and {@see self::reconcile()} keeps it equal to them: it is
 * idempotent (a second call with nothing new writes nothing), and it is the only code that creates, changes or retires a slot.
 *
 * Refs: a hook and a line carry the live ulid frozen with them; a B-roll carries one from the first version frozen with the hand-off
 * on. A B-roll frozen EARLIER has none, so its slot is keyed `{line ref}#{position code}`. When a later version carries real refs, a
 * slot keyed by position code ADOPTS the real ref of the shot that now sits at that same line and code (the clip follows its
 * position at that one moment, and from then on its ref); if the words of that shot differ, the slot is marked "changed" as any
 * changed slot is.
 *
 * What an update does to clips (ruling Q2): a NEW slot opens empty and the submission needs a new submit; a REMOVED slot is retired
 * (hidden, its clip kept, an open upload on it aborted); a CHANGED slot keeps its clip and is marked, and an approved clip on it goes
 * back to "to review". Nothing is ever deleted and an update is never refused.
 *
 * The caller holds the brief lock (and, through {@see FootageSubmissions::lockedFor()}, the submission row).
 */
final class FootageSlots
{
    /**
     * @return array{added: int, retired: int, changed: int, abort: list<array{key: string, upload_id: string}>}
     */
    public static function reconcile(HandoffBrief $brief, FootageSubmission $submission): array
    {
        $wanted = self::wanted($brief);
        $existing = FootageSlot::query()->withoutGlobalScopes()->where('submission_id', $submission->id)->orderBy('id')->lockForUpdate()->get();
        /** @var array<string, array<string, FootageSlot>> $byKey the rows of each block, by lane */
        $byKey = [];
        foreach ($existing as $slot) {
            $byKey[self::key((int) $slot->script_id, $slot->kind, $slot->ref)][$slot->lane] = $slot;
        }

        $out = ['added' => 0, 'retired' => 0, 'changed' => 0, 'abort' => []];
        $kept = [];

        foreach ($wanted as $w) {
            $key = self::key($w['script_id'], $w['kind'], $w['ref']);
            $rows = $byKey[$key] ?? [];
            // Adoption: a B-roll slot keyed by position code takes the real ref of the shot now at that line and code.
            if ($rows === [] && $w['kind'] === FootageSlot::BROLL && $w['fallback'] !== null) {
                $old = $byKey[self::key($w['script_id'], FootageSlot::BROLL, $w['fallback'])][FootageSlot::VIDEO] ?? null;
                if ($old !== null && ! isset($kept[$old->id])) {
                    $old->ref = $w['ref'];
                    $rows = [FootageSlot::VIDEO => $old];
                }
            }

            if ($rows === []) {
                // The voice row is made lazily, when the first voice file starts ({@see self::voiceRowFor()}).
                FootageSlot::query()->withoutGlobalScopes()->create([
                    'agency_id' => $submission->agency_id, 'submission_id' => $submission->id, 'script_id' => $w['script_id'], 'kind' => $w['kind'],
                    'ref' => $w['ref'], 'lane' => FootageSlot::VIDEO, 'code' => $w['code'], 'position' => $w['position'], 'spec_hash' => $w['hash'], 'state' => FootageSlot::EMPTY,
                ]);
                $out['added']++;

                continue;
            }

            foreach ($rows as $slot) {
                $kept[$slot->id] = true;
                if ($slot->retired_at !== null) {
                    $slot->retired_at = null;   // the block came back: its clip is still there
                }
                if ($slot->spec_hash !== $w['hash']) {
                    if ($slot->state !== FootageSlot::EMPTY) {
                        $slot->changed_since_upload = true;
                        if ($slot->state === FootageSlot::APPROVED) {
                            // "an approved file on a changed block goes back to to-review"
                            $slot->state = FootageSlot::UPLOADED;
                            $slot->approved_by_user_id = null;
                            $slot->approved_at = null;
                        }
                        $out['changed']++;
                    }
                    $slot->spec_hash = $w['hash'];
                }
                $slot->code = $w['code'];
                $slot->position = $w['position'];
                if ($slot->isDirty()) {
                    $slot->save();
                }
            }
        }

        foreach ($existing as $slot) {
            if (isset($kept[$slot->id]) || $slot->retired_at !== null) {
                continue;
            }
            $slot->retired_at = Carbon::now();
            $slot->save();
            FootageKeptClips::release([$slot->id]);
            $out['retired']++;
            $open = FootageClip::query()->withoutGlobalScopes()->where('slot_id', $slot->id)->whereIn('status', FootageClip::OPEN)->lockForUpdate()->first();
            if ($open !== null) {
                if ($open->s3_upload_id !== null) {
                    $out['abort'][] = ['key' => $open->object_key, 'upload_id' => $open->s3_upload_id];
                }
                $open->status = FootageClip::ABORTED;
                $open->purge_after = Carbon::now();
                $open->save();
            }
        }

        return $out;
    }

    /**
     * What the brief's current version asks for.
     *
     * @return list<array{script_id: int, kind: string, ref: string, fallback: string|null, code: string|null, position: int, hash: string, spec: array<string, mixed>}>
     */
    public static function wanted(HandoffBrief $brief): array
    {
        $version = HandoffBriefVersion::query()->where('brief_id', $brief->id)->where('number', $brief->current_version)->first();
        if ($version === null) {
            return [];
        }
        $rows = HandoffBriefVersionScript::query()->where('version_id', $version->id)->orderBy('position')->get();
        $versions = WaveScriptVersion::query()->whereIn('id', $rows->pluck('script_version_id')->all())->get()->keyBy('id');

        $out = [];
        foreach ($rows as $row) {
            $content = (array) ($versions->get($row->script_version_id)->content ?? []);
            foreach ((array) ($content['hooks'] ?? []) as $h) {
                $out[] = [
                    'script_id' => (int) $row->script_id, 'kind' => FootageSlot::HOOK, 'ref' => (string) $h['ref'], 'fallback' => null,
                    'code' => isset($h['letter']) ? (string) $h['letter'] : null, 'position' => (int) ($h['position'] ?? 0),
                    'hash' => self::hash([$h['shot_type'] ?? null, $h['visual_description'] ?? null, $h['texts'] ?? []]),
                    'spec' => ['shot_type' => $h['shot_type'] ?? null, 'visual_description' => $h['visual_description'] ?? null, 'texts' => $h['texts'] ?? []],
                ];
            }
            foreach ((array) ($content['lines'] ?? []) as $l) {
                $out[] = [
                    'script_id' => (int) $row->script_id, 'kind' => FootageSlot::LINE, 'ref' => (string) $l['ref'], 'fallback' => null,
                    'code' => isset($l['number']) ? (string) $l['number'] : null, 'position' => (int) ($l['position'] ?? 0),
                    'hash' => self::hash([$l['shot_type'] ?? null, $l['visual_description'] ?? null, $l['texts'] ?? [], (bool) ($l['cta'] ?? false)]),
                    'spec' => ['shot_type' => $l['shot_type'] ?? null, 'visual_description' => $l['visual_description'] ?? null, 'texts' => $l['texts'] ?? [], 'cta' => (bool) ($l['cta'] ?? false)],
                ];
                foreach ((array) ($l['broll'] ?? []) as $b) {
                    $code = (string) ($b['code'] ?? '');
                    $fallback = (string) $l['ref'].'#'.$code;
                    $out[] = [
                        'script_id' => (int) $row->script_id, 'kind' => FootageSlot::BROLL, 'ref' => isset($b['ref']) ? (string) $b['ref'] : $fallback,
                        'fallback' => isset($b['ref']) ? $fallback : null, 'code' => $code, 'position' => (int) ($b['position'] ?? 0),
                        'hash' => self::hash([$b['shot_type'] ?? null, $b['description'] ?? null]),
                        'spec' => ['shot_type' => $b['shot_type'] ?? null, 'visual_description' => $b['description'] ?? null],
                    ];
                }
            }
        }

        return $out;
    }

    /**
     * The row of a block that holds the given lane, made when it does not exist yet (only a hook or a line has a voice row). The caller
     * holds the brief lock and the row it started from; a second maker is caught by the unique key `(…, lane)`.
     */
    public static function rowFor(FootageSlot $any, string $lane): FootageSlot
    {
        $base = FootageSlot::query()->withoutGlobalScopes()->where('submission_id', $any->submission_id)->where('script_id', $any->script_id)
            ->where('kind', $any->kind)->where('ref', $any->ref);
        $row = (clone $base)->where('lane', $lane)->lockForUpdate()->first();
        if ($row !== null) {
            return $row;
        }
        $video = (clone $base)->where('lane', FootageSlot::VIDEO)->firstOrFail();

        return FootageSlot::query()->withoutGlobalScopes()->create([
            'agency_id' => $video->agency_id, 'submission_id' => $video->submission_id, 'script_id' => $video->script_id, 'kind' => $video->kind,
            'ref' => $video->ref, 'lane' => $lane, 'code' => $video->code, 'position' => $video->position, 'spec_hash' => $video->spec_hash,
            'state' => FootageSlot::EMPTY, 'retired_at' => $video->retired_at,
        ])->refresh();
    }

    /**
     * The rows of each block, in the order of the brief: `video` and `voice` (null when that row does not exist). The block is
     * addressed by its `video` row (its `id` in a payload); every file has its own row ulid.
     *
     * @param  iterable<FootageSlot>  $slots
     * @return list<array{key: string, video: FootageSlot, voice: FootageSlot|null, rows: list<FootageSlot>}>
     */
    public static function blocks(iterable $slots): array
    {
        $by = [];
        foreach ($slots as $s) {
            $by[$s->blockKey()][$s->lane] = $s;
        }
        $out = [];
        foreach ($by as $key => $lanes) {
            $video = $lanes[FootageSlot::VIDEO] ?? null;
            if ($video === null) {
                continue;   // never made: reconcile always makes the video row first
            }
            $voice = $lanes[FootageSlot::VOICE] ?? null;
            $out[] = ['key' => (string) $key, 'video' => $video, 'voice' => $voice, 'rows' => $voice === null ? [$video] : [$video, $voice]];
        }

        return $out;
    }

    public static function key(int $scriptId, string $kind, string $ref): string
    {
        return $scriptId.'|'.$kind.'|'.$ref;
    }

    /** @param  array<int, mixed>  $parts */
    private static function hash(array $parts): string
    {
        return sha1((string) json_encode($parts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
