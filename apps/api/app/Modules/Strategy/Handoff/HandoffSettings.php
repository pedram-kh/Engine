<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Handoff;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Facades\Audit;
use App\Modules\Brands\Models\Brand;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Models\WaveHandoffSetting;
use App\Modules\Strategy\Services\StrategyGuard;
use App\Modules\Strategy\Services\StrategyText;
use App\Modules\Waves\Models\Wave;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * PL-6.2 Q5: the wave level of the three dates, and the one "Notes for creators" block. The wave starts from the agency rule and
 * holds real dates the agency can change; an empty acknowledge date means "the agency rule, applied on the send day".
 *
 * The row is created by the first SAVE or the first SEND (never by a read, never at wave creation: a wave of a normal installation is
 * not touched). Until then the screen shows what the rule would give today.
 */
final class HandoffSettings
{
    public const int NOTES_MAX = 4000;

    /**
     * What the wave holds now (or would start from): film and upload as real dates; ack null when the wave leaves it to the rule.
     *
     * @return array{ack_by_on: string|null, film_by_on: string, upload_by_on: string, creator_notes: string|null, stored: bool}
     */
    public static function of(Wave $wave, Agency $agency): array
    {
        $row = WaveHandoffSetting::query()->where('wave_id', $wave->id)->first();
        $rule = HandoffDates::fromRule($agency, $wave->go_live_on, CarbonImmutable::today());

        return [
            'ack_by_on' => $row?->ack_by_on?->toDateString(),
            'film_by_on' => $row?->film_by_on?->toDateString() ?? $rule['film']->toDateString(),
            'upload_by_on' => $row?->upload_by_on?->toDateString() ?? $rule['upload']->toDateString(),
            'creator_notes' => $row?->creator_notes,
            'stored' => $row !== null,
        ];
    }

    /**
     * Inside the wave lock: the row, created from the agency rule when the wave has none yet.
     */
    public static function lockedRow(Wave $locked, Agency $agency): WaveHandoffSetting
    {
        $row = WaveHandoffSetting::query()->where('wave_id', $locked->id)->lockForUpdate()->first();
        if ($row !== null) {
            return $row;
        }
        $rule = HandoffDates::fromRule($agency, $locked->go_live_on, CarbonImmutable::today());

        return WaveHandoffSetting::query()->create([
            'agency_id' => $locked->agency_id, 'wave_id' => $locked->id, 'ack_by_on' => null,
            'film_by_on' => $rule['film']->toDateString(), 'upload_by_on' => $rule['upload']->toDateString(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $input  keys present are changed: ack_by_on (nullable), film_by_on, upload_by_on, creator_notes (nullable)
     * @return array{ack_by_on: string|null, film_by_on: string, upload_by_on: string, creator_notes: string|null, stored: bool}
     *
     * @throws HandoffRefused
     */
    public function save(Brand $brand, Wave $wave, User $actor, Agency $agency, array $input): array
    {
        StrategyGuard::assertBrandWritable($brand);

        DB::transaction(function () use ($wave, $actor, $agency, $input): void {
            $locked = StrategyGuard::lockWave($wave);
            $row = self::lockedRow($locked, $agency);

            $changed = [];
            foreach (['ack_by_on', 'film_by_on', 'upload_by_on'] as $field) {
                if (array_key_exists($field, $input)) {
                    $value = $input[$field] === null ? null : CarbonImmutable::parse((string) $input[$field])->toDateString();
                    if ($value === null && $field !== 'ack_by_on') {
                        throw new HandoffRefused(HandoffRefused::DATES_OUT_OF_ORDER, 'The film-by and upload-by dates cannot be empty.');
                    }
                    if ($value !== $row->{$field}?->toDateString()) {
                        $row->{$field} = $value === null ? null : Carbon::parse($value);
                        $changed[] = $field;
                    }
                }
            }
            if (array_key_exists('creator_notes', $input)) {
                $notes = StrategyText::clean($input['creator_notes']);
                if ($notes !== null && mb_strlen($notes) > self::NOTES_MAX) {
                    throw new HandoffRefused('handoff.notes_too_long', 'The notes for creators are too long.');
                }
                if ($notes !== $row->creator_notes) {
                    $row->creator_notes = $notes;
                    $changed[] = 'creator_notes';
                }
            }

            self::assertOrder(
                $row->ack_by_on?->toDateString(),
                $row->film_by_on?->toDateString() ?? '',
                $row->upload_by_on?->toDateString() ?? '',
                $locked->go_live_on->toDateString(),
            );

            if ($changed !== []) {
                $row->updated_by_user_id = $actor->id;
                $row->save();
                Audit::log(
                    action: AuditAction::HandoffSettingsUpdated,
                    actor: $actor,
                    subject: $locked,
                    // Literal keys: the wave and the NAMES of the fields that changed. Never a date value, never the notes.
                    metadata: ['wave' => $locked->ulid, 'changed' => $changed],
                    agencyId: $locked->agency_id,
                );
            }
        });

        return self::of($wave->fresh() ?? $wave, $agency);
    }

    /** acknowledge by (optional) <= film by <= upload by <= go-live; dates as Y-m-d strings. */
    public static function assertOrder(?string $ack, string $film, string $upload, ?string $goLive = null): void
    {
        if (($ack !== null && $ack > $film) || $film > $upload || ($goLive !== null && $upload > $goLive)) {
            throw new HandoffRefused(
                HandoffRefused::DATES_OUT_OF_ORDER,
                'The dates must be in order: acknowledge by, then film by, then upload by, and upload by no later than the go-live date.',
            );
        }
    }
}
