<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Footage;

use App\Modules\Strategy\Models\FootageClip;
use App\Modules\Strategy\Models\FootageSlot;
use App\Modules\Strategy\Models\FootageSubmission;
use App\Modules\Strategy\Models\HandoffBrief;
use App\Modules\Strategy\Models\WaveScript;

/**
 * PL-6.3: the shapes the footage routes return. Allow-listed keys only, ids are ulids, and NO LINK is ever in here (a link is minted by
 * its own route, for one person, and is never stored or logged). The agency never receives the creator's file name; the creator never
 * receives another person's note beyond the agency's re-film note on her own slot.
 */
final class FootagePresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function forCreator(HandoffBrief $brief, FootageSubmission $submission, string $assignmentUlid): array
    {
        $slots = FootageSubmissions::visibleSlots($submission);
        $clips = self::clipsOf($slots->values()->all());
        $open = FootageClip::query()->withoutGlobalScopes()->whereIn('slot_id', $slots->pluck('id')->all())->whereIn('status', FootageClip::OPEN)->get()->keyBy('slot_id');
        $numbers = WaveScript::query()->withoutGlobalScopes()->whereIn('id', $slots->pluck('script_id')->unique()->all())->pluck('number', 'id');

        $rows = [];
        foreach (FootageSlots::blocks($slots) as $block) {
            $editable = false;
            $files = [];
            foreach ([FootageSlot::VIDEO => $block['video'], FootageSlot::VOICE => $block['voice']] as $lane => $row) {
                // A hook or a line may still be given the file of a lane that has no row yet; a B-roll has no voice lane.
                $spare = new FootageSlot(['state' => FootageSlot::EMPTY]);
                $spare->retired_at = null;
                $may = $row !== null ? FootageContext::mayTouch($submission, $row) : ($block['video']->kind !== FootageSlot::BROLL && FootageContext::mayTouch($submission, $spare));
                $editable = $editable || $may;
                $files[$lane] = $row === null ? null : self::file($row, $may, $clips, $open->get($row->id));
            }
            $rows[] = self::block($block, (int) ($numbers[$block['video']->script_id] ?? 0)) + [
                'said_text' => $block['video']->said_text,
                'editable' => $editable,
                'video' => $files[FootageSlot::VIDEO],
                'voice' => $files[FootageSlot::VOICE],
            ];
        }

        return [
            'assignment' => $assignmentUlid,
            'state' => $submission->state,
            'submitted_at' => $submission->submitted_at?->toIso8601String(),
            'resubmitted_at' => $submission->resubmitted_at?->toIso8601String(),
            'refilm_round' => $submission->refilm_round,
            'progress' => FootageSubmissions::progress($slots),
            'limits' => ['max_bytes' => FootageLimits::MAX_BYTES, 'part_bytes' => FootageLimits::PART_BYTES, 'containers' => [FootageLimits::MP4, FootageLimits::MOV], 'audio_containers' => FootageLimits::AUDIO],
            'slots' => $rows,
            'extras' => FootageExtras::present($submission, forCreator: true, brief: $brief),
        ];
    }

    /**
     * What an agency person reviews: the script text beside the clips, slot by slot. No file name, no link.
     *
     * @return array<string, mixed>
     */
    public static function forAgency(HandoffBrief $brief, ?FootageSubmission $submission): array
    {
        if ($submission === null) {
            return ['state' => FootageSubmission::NOT_STARTED, 'progress' => FootageSubmissions::progress(collect()), 'slots' => []];
        }
        $slots = FootageSubmissions::visibleSlots($submission);
        $clips = self::clipsOf($slots->values()->all());
        $earlier = FootageKeptClips::of(array_values(array_map('intval', $slots->pluck('id')->all())));
        $numbers = WaveScript::query()->withoutGlobalScopes()->whereIn('id', $slots->pluck('script_id')->unique()->all())->pluck('number', 'id');
        $specs = [];
        foreach (FootageSlots::wanted($brief) as $w) {
            $specs[FootageSlots::key($w['script_id'], $w['kind'], $w['ref'])] = $w['spec'];
        }

        $rows = [];
        foreach (FootageSlots::blocks($slots) as $block) {
            $video = $block['video'];
            $rows[] = self::block($block, (int) ($numbers[$video->script_id] ?? 0)) + [
                'spec' => $specs[FootageSlots::key((int) $video->script_id, $video->kind, $video->ref)] ?? null,
                'said_text' => $video->said_text,
                'video' => self::file($video, false, $clips, null, forAgency: true) + ['refilmed' => self::refilmed($earlier[$video->id] ?? null)],
                'voice' => $block['voice'] === null ? null : self::file($block['voice'], false, $clips, null, forAgency: true) + ['refilmed' => self::refilmed($earlier[$block['voice']->id] ?? null)],
            ];
        }

        return [
            'state' => $submission->state,
            'submitted_at' => $submission->submitted_at?->toIso8601String(),
            'resubmitted_at' => $submission->resubmitted_at?->toIso8601String(),
            'approved_at' => $submission->approved_at?->toIso8601String(),
            'refilm_round' => $submission->refilm_round,
            'progress' => FootageSubmissions::progress($slots),
            'slots' => $rows,
            'extras' => FootageExtras::present($submission, forCreator: false),
        ];
    }

    /**
     * @param  list<int>  $uploaded  the part numbers the store holds
     * @return array<string, mixed>
     */
    public static function upload(FootageClip $clip, array $uploaded, bool $resumed): array
    {
        sort($uploaded);

        return [
            'clip' => $clip->ulid,
            'status' => $clip->status,
            'bytes' => $clip->declared_bytes,
            'part_bytes' => $clip->part_size,
            'part_count' => FootageLimits::partCount($clip->declared_bytes),
            'uploaded_parts' => $uploaded,
            'resumed' => $resumed,
            'expires_at' => $clip->expires_at->toIso8601String(),
        ];
    }

    /**
     * The one-line footage state of each brief of a wave, for the creators list (one query for the submissions and one for the slots).
     * A brief with no submission has no entry. No clip, no file name, no link.
     *
     * @param  array<int, int>  $briefIds
     * @return array<int, array{state: string, slots: int, filled: int, approved: int, refilm: int}>
     */
    public static function summaries(array $briefIds): array
    {
        if ($briefIds === []) {
            return [];
        }
        $subs = FootageSubmission::query()->withoutGlobalScopes()->whereIn('brief_id', $briefIds)->get(['id', 'brief_id', 'state']);
        if ($subs->isEmpty()) {
            return [];
        }
        $slots = FootageSlot::query()->withoutGlobalScopes()->whereIn('submission_id', $subs->pluck('id')->all())->whereNull('retired_at')
            ->get(['id', 'submission_id', 'script_id', 'kind', 'ref', 'lane', 'state'])->groupBy('submission_id');
        $out = [];
        foreach ($subs as $s) {
            // The same function as everywhere: blocks, not files.
            $p = FootageSubmissions::progress($slots[$s->id] ?? collect());
            $out[(int) $s->brief_id] = ['state' => $s->state, 'slots' => $p['total'], 'filled' => $p['uploaded'], 'approved' => $p['approved'], 'refilm' => $p['refilm_asked']];
        }

        return $out;
    }

    /**
     * One block: `id` is its video row's ulid; `state` and `changed` are derived from its files.
     *
     * @param  array{key: string, video: FootageSlot, voice: FootageSlot|null, rows: list<FootageSlot>}  $block
     * @return array<string, mixed>
     */
    private static function block(array $block, int $scriptNumber): array
    {
        $v = $block['video'];
        $note = null;
        foreach ($block['rows'] as $r) {
            if ($r->state === FootageSlot::REFILM_ASKED || $r->refilm_at !== null) {
                $note ??= $r->refilm_note;
            }
        }

        return [
            'id' => $v->ulid, 'script' => $scriptNumber, 'kind' => $v->kind, 'ref' => $v->ref, 'code' => $v->code, 'position' => $v->position,
            'required' => $v->isRequired(), 'state' => FootageSubmissions::blockState($block['rows']),
            'changed' => count(array_filter($block['rows'], static fn (FootageSlot $r): bool => $r->changed_since_upload)) > 0,
            'refilm_note' => $note,
        ];
    }

    /**
     * One FILE of a block: its own row ulid (what Approve, Ask to re-film and a new upload address), state, note, clip and open upload.
     *
     * @param  array<int, FootageClip>  $clips
     * @return array<string, mixed>
     */
    private static function file(FootageSlot $row, bool $editable, array $clips, ?FootageClip $openClip, bool $forAgency = false): array
    {
        $clip = $row->current_clip_id === null ? null : ($clips[$row->current_clip_id] ?? null);
        $out = [
            'id' => $row->ulid, 'state' => $row->state, 'changed' => $row->changed_since_upload,
            'refilm_note' => $row->state === FootageSlot::REFILM_ASKED || $row->refilm_at !== null ? $row->refilm_note : null,
            'clip' => $clip === null ? null : ['id' => $clip->ulid, 'bytes' => $clip->actual_bytes, 'container' => $clip->container, 'completed_at' => $clip->completed_at?->toIso8601String()],
        ];
        if ($forAgency) {
            return $out;
        }
        if ($clip !== null) {
            $out['clip']['name'] = $clip->original_filename;
        }

        return $out + [
            'editable' => $editable,
            'open_upload' => $openClip === null ? null : ['id' => $openClip->ulid, 'status' => $openClip->status, 'bytes' => $openClip->declared_bytes, 'name' => $openClip->original_filename],
        ];
    }

    /**
     * C9: this file was re-filmed: the agency's note, when it was asked, and the earlier clip while it is kept. Null: never re-filmed
     * (or before this was kept).
     *
     * @return array{note: string|null, asked_at: string|null, clip: array{id: string, bytes: int|null, container: string|null}|null}|null
     */
    private static function refilmed(?FootageClip $earlier): ?array
    {
        return $earlier === null ? null : [
            'note' => $earlier->refilm_note,
            'asked_at' => $earlier->refilm_asked_at?->toIso8601String(),
            'clip' => FootageKeptClips::isLive($earlier) ? ['id' => $earlier->ulid, 'bytes' => $earlier->actual_bytes, 'container' => $earlier->container] : null,
        ];
    }

    /**
     * @param  array<int, FootageSlot>  $slots
     * @return array<int, FootageClip>
     */
    private static function clipsOf(array $slots): array
    {
        $ids = array_values(array_filter(array_map(static fn (FootageSlot $s): ?int => $s->current_clip_id, $slots)));
        if ($ids === []) {
            return [];
        }

        return FootageClip::query()->withoutGlobalScopes()->whereIn('id', $ids)->get()->keyBy('id')->all();
    }
}
