<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Handoff;

use App\Core\Tenancy\BelongsToAgencyScope;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Facades\Audit;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\CampaignAssignment;
use App\Modules\Campaigns\Services\CampaignAssignmentStateMachine;
use App\Modules\Creators\Models\Creator;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Footage\FootageKeptClips;
use App\Modules\Strategy\Footage\FootageStorage;
use App\Modules\Strategy\Footage\FootageStorageFailed;
use App\Modules\Strategy\Models\FootageClip;
use App\Modules\Strategy\Models\FootageSlot;
use App\Modules\Strategy\Models\FootageSubmission;
use App\Modules\Strategy\Models\HandoffBrief;
use App\Modules\Strategy\Models\HandoffBriefVersion;
use App\Modules\Strategy\Models\HandoffBriefVersionScript;
use App\Modules\Strategy\Models\WaveCreator;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Strategy\Models\WaveScriptVersion;
use App\Modules\Strategy\Models\WaveScriptVersionImage;
use App\Modules\Strategy\Services\ScriptConcept;
use App\Modules\Strategy\Services\StrategyText;
use App\Modules\Strategy\Services\WaveCreatorBoardRules;
use App\Modules\Strategy\Services\WaveCreatorGuard;
use App\Modules\Waves\Models\Wave;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * PL-6.2: the creator's own side of the hand-off: read the brief, acknowledge it, decline it, and fetch a picture of it.
 *
 * Ownership is STRUCTURAL: the brief is looked up by the signed-in creator's id; an assignment that is not hers, or has no brief, or
 * whose brief is declined, is the same 404. She is served ONLY what was sent (the frozen script versions of the brief's current
 * version and the notes as sent): never the live script, never the client's comments or answers, never another creator's slot.
 *
 * Locks: ACKNOWLEDGE takes only the brief row (a creator route never takes a lock before the wave in the order of
 * {@see HandoffSendService}). DECLINE takes the wave, then the slot, the assignment, the brief: the same direction as a send.
 */
final class HandoffCreatorService
{
    public const int REASON_MAX = 1000;

    public function __construct(
        private readonly CampaignAssignmentStateMachine $machine,
        private readonly HandoffNotifier $notifier,
        private readonly FootageStorage $footageStorage,
    ) {}

    /**
     * The brief as the creator reads it. Marks it viewed at the current version (first view stamps `viewed_at`).
     *
     * @return array<string, mixed>
     *
     * @throws HandoffRefused
     */
    public function view(Creator $creator, string $assignmentUlid, bool $markViewed = true): array
    {
        $brief = $this->briefOf($creator, $assignmentUlid);
        $declined = $brief->declined_at !== null;
        // Read BEFORE this view stamps the version: "updated" means a version she has not opened yet (the first view of version 1 is not an update).
        $updated = $brief->viewed_version !== null && $brief->viewed_version < $brief->current_version;

        if ($markViewed && ! $declined) {
            $this->markViewed($brief);
        }

        $version = HandoffBriefVersion::query()->where('brief_id', $brief->id)->where('number', $brief->current_version)->firstOrFail();
        $rows = HandoffBriefVersionScript::query()->where('version_id', $version->id)->orderBy('position')->get();
        $versions = WaveScriptVersion::query()->whereIn('id', $rows->pluck('script_version_id')->all())->get()->keyBy('id');
        $scripts = WaveScript::query()->withoutGlobalScopes()->whereIn('id', $rows->pluck('script_id')->all())->get()->keyBy('id');
        $images = WaveScriptVersionImage::query()->whereIn('version_id', $versions->keys()->all())->get()->keyBy('ulid');

        $assignment = CampaignAssignment::query()->withoutGlobalScope(BelongsToAgencyScope::class)->findOrFail($brief->assignment_id);
        $campaign = Campaign::query()->withoutGlobalScope(BelongsToAgencyScope::class)->find($assignment->campaign_id);
        $base = '/api/v1/creators/me/assignments/'.$assignment->ulid.'/brief/images/';

        $payload = [];
        foreach ($rows as $row) {
            $sv = $versions->get($row->script_version_id);
            if ($sv === null) {
                continue;
            }
            $payload[] = ['changed' => $row->changed] + $this->scriptPayload($sv, $scripts->get($row->script_id)->number ?? 0, $images, $base);
        }

        return [
            'assignment' => $assignment->ulid,
            'campaign_name' => $campaign?->name,
            'version' => $brief->current_version,
            'sent_at' => $brief->sent_at->toIso8601String(),
            'updated' => $updated,
            'dates' => [
                'acknowledge_by' => $brief->ack_due_on->toDateString(),
                'film_by' => $brief->film_due_on->toDateString(),
                'upload_by' => $brief->upload_due_on->toDateString(),
                'time_zone' => HandoffClock::storedZone($creator),
            ],
            'dates_changed' => $brief->dates_changed_at !== null,
            'notes' => $version->creator_notes,
            'acknowledged_at' => $brief->acknowledged_at?->toIso8601String(),
            'declined_at' => $brief->declined_at?->toIso8601String(),
            'scripts' => $payload,
        ];
    }

    /**
     * Idempotent: a second acknowledge changes nothing and says the same thing. The first one tells the agency, once (staging walk B11).
     *
     * @throws HandoffRefused
     */
    public function acknowledge(Creator $creator, User $actor, string $assignmentUlid): HandoffBrief
    {
        $found = $this->briefOf($creator, $assignmentUlid);

        $first = false;
        $brief = DB::transaction(function () use ($found, $actor, &$first): HandoffBrief {
            $brief = HandoffBrief::query()->withoutGlobalScopes()->whereKey($found->id)->lockForUpdate()->firstOrFail();
            if ($brief->declined_at !== null) {
                throw new HandoffRefused(HandoffRefused::DECLINED, 'You declined this brief.', 409);
            }
            if ($brief->acknowledged_at === null) {
                $first = true;
                $brief->acknowledged_at = now();
                if ($brief->viewed_at === null) {
                    $brief->viewed_at = now();
                }
                $brief->viewed_version = $brief->current_version;
                $brief->save();
                Audit::log(
                    action: AuditAction::HandoffBriefAcknowledged,
                    actor: $actor,
                    subject: $brief,
                    metadata: ['wave_id' => $brief->wave_id, 'assignment_id' => $brief->assignment_id, 'version' => $brief->current_version],
                    agencyId: $brief->agency_id,
                );
            }

            return $brief;
        });
        if ($first) {
            $this->notifier->agencyAcknowledged($brief);
        }

        return $brief;
    }

    /**
     * Q7: a creator can decline any time after Confirmed and until she submits her footage (PL-6.3: then it is refused, `brief.footage_submitted`).
     * One transaction: the assignment ends `cancelled` / `declined_after_confirmed`, the calendar entry is deleted, the exclusivity hold
     * is released (a cancelled assignment holds nothing), the card moves to Dropped so "Replace" works. The reason is kept in the brief
     * record and is never put in an audit payload, a notification or a chat line.
     *
     * @throws HandoffRefused
     */
    public function decline(Creator $creator, User $actor, string $assignmentUlid, ?string $reason): HandoffBrief
    {
        $found = $this->briefOf($creator, $assignmentUlid);
        $reason = StrategyText::clean($reason);
        // The reason is required (a person is told why; the DB pairs declined_at with it) and bounded.
        if ($reason === null || mb_strlen($reason) > self::REASON_MAX) {
            throw new HandoffRefused(HandoffRefused::REASON_REQUIRED, $reason === null ? 'Please tell the agency why you are declining.' : 'The reason is too long.', 422);
        }

        $wave = Wave::query()->withoutGlobalScope(BelongsToAgencyScope::class)->findOrFail($found->wave_id);

        /** @var list<array{key: string, upload_id: string}> $abort */
        $abort = [];
        /** @var HandoffBrief $brief */
        $brief = WaveCreatorGuard::transaction($wave, function (Wave $locked) use ($found, $actor, $reason, &$abort): HandoffBrief {
            $slot = WaveCreator::query()->withoutGlobalScope(BelongsToAgencyScope::class)->whereKey($found->wave_creator_id)->lockForUpdate()->firstOrFail();
            $assignment = CampaignAssignment::query()->withoutGlobalScope(BelongsToAgencyScope::class)->whereKey($found->assignment_id)->lockForUpdate()->firstOrFail();
            $brief = HandoffBrief::query()->withoutGlobalScopes()->whereKey($found->id)->lockForUpdate()->firstOrFail();

            if ($brief->declined_at !== null) {
                return $brief;   // idempotent
            }

            // PL-6.3: once the footage is submitted she can no longer decline. Before that, an upload still being sent is abandoned (the
            // clips that finished are KEPT: footage is kept).
            $footage = FootageSubmission::query()->withoutGlobalScopes()->where('brief_id', $brief->id)->lockForUpdate()->first();
            if ($footage !== null && $footage->isSubmitted()) {
                throw new HandoffRefused(HandoffRefused::FOOTAGE_SUBMITTED, 'You already submitted your footage, so you can no longer decline.', 409);
            }
            if ($footage !== null) {
                $open = FootageClip::query()->withoutGlobalScopes()->whereIn('slot_id', fn ($q) => $q->select('id')->from('footage_slots')->where('submission_id', $footage->id))
                    ->whereIn('status', FootageClip::OPEN)->orderBy('id')->lockForUpdate()->get();
                foreach ($open as $clip) {
                    if ($clip->s3_upload_id !== null) {
                        $abort[] = ['key' => $clip->object_key, 'upload_id' => $clip->s3_upload_id];
                    }
                    $clip->status = FootageClip::ABORTED;
                    $clip->purge_after = now();
                    $clip->save();
                }
                FootageKeptClips::release(array_values(array_map('intval', FootageSlot::query()->withoutGlobalScopes()->where('submission_id', $footage->id)->pluck('id')->all())));
            }

            $this->machine->endDeclinedAfterConfirmed($assignment, $actor, ['wave_id' => $locked->id, 'slot' => $slot->slot]);
            CampaignWorkEntry::remove($assignment->id);
            WaveCreatorBoardRules::dropDeclined($locked, $slot, $actor);

            $brief->declined_at = now();
            $brief->decline_reason = $reason;
            $brief->save();

            Audit::log(
                action: AuditAction::HandoffBriefDeclined,
                actor: $actor,
                subject: $brief,
                // Literal keys. Never the reason (a required, personal sentence).
                metadata: ['wave_id' => $locked->id, 'slot' => $slot->slot, 'assignment_id' => $assignment->id, 'version' => $brief->current_version],
                agencyId: $locked->agency_id,
            );

            return $brief;
        });

        foreach ($abort as $one) {
            try {
                $this->footageStorage->abort($one['key'], $one['upload_id']);
            } catch (FootageStorageFailed) {
                // the footage sweeper retries (the row is aborted with `purge_after`)
            }
        }
        $this->notifier->agencyAlert($brief, 'declined');

        return $brief;
    }

    /**
     * One picture of the CURRENT sent version, for the streaming route: null when it is not part of what was sent to this creator.
     *
     * @return array{key: string, thumb: string|null, mime: string}|null
     */
    public function image(Creator $creator, string $assignmentUlid, string $imageUlid): ?array
    {
        try {
            $brief = $this->briefOf($creator, $assignmentUlid);
        } catch (HandoffRefused) {
            return null;
        }
        $version = HandoffBriefVersion::query()->where('brief_id', $brief->id)->where('number', $brief->current_version)->first();
        if ($version === null) {
            return null;
        }
        $versionIds = HandoffBriefVersionScript::query()->where('version_id', $version->id)->pluck('script_version_id')->all();
        $image = WaveScriptVersionImage::query()->whereIn('version_id', $versionIds)->where('ulid', $imageUlid)->first();

        return $image === null ? null : ['key' => $image->storage_key, 'thumb' => $image->thumb_key, 'mime' => (string) $image->mime_type];
    }

    private function markViewed(HandoffBrief $brief): void
    {
        if ($brief->viewed_version === $brief->current_version && $brief->viewed_at !== null) {
            return;
        }
        DB::transaction(static function () use ($brief): void {
            $locked = HandoffBrief::query()->withoutGlobalScopes()->whereKey($brief->id)->lockForUpdate()->first();
            if ($locked === null) {
                return;
            }
            $locked->viewed_at ??= now();
            $locked->viewed_version = $locked->current_version;
            $locked->save();
            $brief->setRawAttributes($locked->getAttributes(), true);
        });
    }

    /** @throws HandoffRefused */
    private function briefOf(Creator $creator, string $assignmentUlid): HandoffBrief
    {
        $assignment = CampaignAssignment::query()->withoutGlobalScope(BelongsToAgencyScope::class)
            ->where('creator_id', $creator->id)->where('ulid', $assignmentUlid)->first();
        $brief = $assignment === null ? null : HandoffBrief::query()->withoutGlobalScopes()
            ->where('assignment_id', $assignment->id)->where('creator_id', $creator->id)->first();
        if ($brief === null) {
            throw new HandoffRefused(HandoffRefused::NOT_FOUND, 'No brief found.', 404);
        }

        return $brief;
    }

    /**
     * @param  Collection<string, WaveScriptVersionImage>  $images
     * @return array<string, mixed>
     */
    private function scriptPayload(WaveScriptVersion $sv, int $number, $images, string $base): array
    {
        $c = $sv->content;
        $imageOut = static function (array $ids) use ($images, $base): array {
            $out = [];
            foreach ($ids as $id) {
                $row = $images->get($id);
                if ($row !== null) {
                    $out[] = [
                        'id' => $row->ulid, 'position' => $row->position,
                        'file_url' => $base.$row->ulid.'/file',
                        'thumbnail_url' => $row->thumb_key !== null ? $base.$row->ulid.'/thumbnail' : null,
                    ];
                }
            }

            return $out;
        };

        $hooks = [];
        foreach ((array) ($c['hooks'] ?? []) as $h) {
            $hooks[] = [
                'id' => $h['ref'], 'letter' => $h['letter'], 'shot_type' => $h['shot_type'], 'visual_description' => $h['visual_description'],
                'texts' => ['audio' => $h['texts']['audio'] ?? [], 'overlay' => $h['texts']['overlay'] ?? []],
                'images' => $imageOut((array) ($h['images'] ?? [])),
            ];
        }
        $lines = [];
        foreach ((array) ($c['lines'] ?? []) as $l) {
            $lines[] = [
                'id' => $l['ref'], 'number' => $l['number'], 'cta' => $l['cta'], 'shot_type' => $l['shot_type'],
                'visual_description' => $l['visual_description'], 'texts' => $l['texts'] ?? [], 'broll' => $l['broll'] ?? [],
                'images' => $imageOut((array) ($l['images'] ?? [])),
            ];
        }

        return [
            'number' => $c['script']['number'] ?? $number,
            'version' => $sv->number,
            'languages' => $c['languages'] ?? ['en'],
            'brief' => $c['brief'] ?? null,
            'idea' => ScriptConcept::forCreator($c),
            'hooks' => $hooks,
            'lines' => $lines,
        ];
    }
}
