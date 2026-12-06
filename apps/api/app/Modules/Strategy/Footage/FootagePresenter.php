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
        foreach ($slots as $slot) {
            $clip = $slot->current_clip_id === null ? null : ($clips[$slot->current_clip_id] ?? null);
            $openClip = $open->get($slot->id);
            $rows[] = self::slot($slot, (int) ($numbers[$slot->script_id] ?? 0)) + [
                'said_text' => $slot->said_text,
                'editable' => FootageContext::mayTouch($submission, $slot),
                'clip' => $clip === null ? null : ['id' => $clip->ulid, 'bytes' => $clip->actual_bytes, 'container' => $clip->container, 'name' => $clip->original_filename, 'completed_at' => $clip->completed_at?->toIso8601String()],
                'open_upload' => $openClip === null ? null : ['id' => $openClip->ulid, 'status' => $openClip->status, 'bytes' => $openClip->declared_bytes, 'name' => $openClip->original_filename],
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
        $numbers = WaveScript::query()->withoutGlobalScopes()->whereIn('id', $slots->pluck('script_id')->unique()->all())->pluck('number', 'id');
        $specs = [];
        foreach (FootageSlots::wanted($brief) as $w) {
            $specs[FootageSlots::key($w['script_id'], $w['kind'], $w['ref'])] = $w['spec'];
        }

        $rows = [];
        foreach ($slots as $slot) {
            $clip = $slot->current_clip_id === null ? null : ($clips[$slot->current_clip_id] ?? null);
            $rows[] = self::slot($slot, (int) ($numbers[$slot->script_id] ?? 0)) + [
                'spec' => $specs[FootageSlots::key((int) $slot->script_id, $slot->kind, $slot->ref)] ?? null,
                'said_text' => $slot->said_text,
                'clip' => $clip === null ? null : ['id' => $clip->ulid, 'bytes' => $clip->actual_bytes, 'container' => $clip->container, 'completed_at' => $clip->completed_at?->toIso8601String()],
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
            ->get(['submission_id', 'state'])->groupBy('submission_id');
        $out = [];
        foreach ($subs as $s) {
            $rows = $slots[$s->id] ?? collect();
            $out[(int) $s->brief_id] = [
                'state' => $s->state,
                'slots' => $rows->count(),
                'filled' => $rows->where('state', '!=', 'empty')->count(),
                'approved' => $rows->where('state', 'approved')->count(),
                'refilm' => $rows->where('state', 'refilm_asked')->count(),
            ];
        }

        return $out;
    }

    /** @return array<string, mixed> */
    private static function slot(FootageSlot $slot, int $scriptNumber): array
    {
        return [
            'id' => $slot->ulid, 'script' => $scriptNumber, 'kind' => $slot->kind, 'ref' => $slot->ref, 'code' => $slot->code, 'position' => $slot->position,
            'required' => $slot->isRequired(), 'state' => $slot->state, 'changed' => $slot->changed_since_upload,
            'refilm_note' => $slot->state === FootageSlot::REFILM_ASKED || $slot->refilm_at !== null ? $slot->refilm_note : null,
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
