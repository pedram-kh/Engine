<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Handoff;

use App\Core\Tenancy\BelongsToAgencyScope;
use App\Modules\Agencies\Enums\AgencyRole;
use App\Modules\Agencies\Models\AgencyMembership;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Enums\NotificationType;
use App\Modules\Notifications\Services\NotificationService;
use App\Modules\Strategy\Handoff\Mail\HandoffBriefMail;
use App\Modules\Strategy\Models\HandoffBrief;
use App\Modules\Waves\Models\Wave;
use Illuminate\Support\Facades\Mail;

/**
 * PL-6.2: every message of the hand-off, in one place, so the rules about channels live in one file.
 *
 *  - "Brief received" (`handoff.brief_sent`): in-app, push, and mail (the user's e-mail preference applies: Q9).
 *  - "Brief updated": in-app and push.
 *  - Reminders (the day before a date): in-app and push ONLY. There is no mail call in {@see self::reminder()}: that is the rule
 *    (the preference matrix cannot make a channel unavailable, so the code path simply does not exist). Pinned by a source test.
 *  - "Overdue" (not acknowledged in time): in-app, push, and mail (preference applies).
 *  - The agency alert: in-app only, to the person who sent the brief (or, when they are gone, the agency's admins).
 *
 * Every data bag holds ids and the campaign name only: never a date, a script text, the notes, or the creator's reason. A creator who
 * is scheduled for deletion, in an erasure claim or erased is told nothing (the rule of every creator notice).
 */
final class HandoffNotifier
{
    public function __construct(private readonly NotificationService $notifications) {}

    public function briefSent(HandoffBrief $brief, ?User $actor): bool
    {
        return $this->toCreator($brief, NotificationType::HandoffBriefSent, $actor, [], HandoffBriefMail::RECEIVED);
    }

    public function briefUpdated(HandoffBrief $brief, ?User $actor): bool
    {
        return $this->toCreator($brief, NotificationType::HandoffBriefUpdated, $actor, [], null);
    }

    /** @param  'ack'|'film'|'upload'  $date */
    public function reminder(HandoffBrief $brief, string $date): bool
    {
        // No mail argument: a reminder is never mailed.
        return $this->toCreator($brief, NotificationType::HandoffReminderSent, null, ['kind' => $date], null);
    }

    public function ackOverdue(HandoffBrief $brief): bool
    {
        return $this->toCreator($brief, NotificationType::HandoffAckOverdue, null, [], HandoffBriefMail::OVERDUE);
    }

    /**
     * PL-6.3: news about the creator's footage: a re-film was asked, the footage is approved, or a film-by or upload-by date has passed.
     * In-app and push ONLY (there is no mail argument: the rule is the absence of the code path, pinned by the source test). The data bag
     * holds ids and the campaign name only: never a note, a file name or a link.
     *
     * @param  'refilm'|'approved'|'film_passed'|'upload_passed'  $kind
     */
    public function footageToCreator(HandoffBrief $brief, string $kind, ?User $actor = null): bool
    {
        return $this->toCreator($brief, NotificationType::HandoffFootageCreator, $actor, ['kind' => $kind], null);
    }

    /**
     * @param  'ack_overdue'|'declined'|'footage_submitted'|'footage_resubmitted'|'upload_passed'  $kind
     * @return int how many people were told
     */
    public function agencyAlert(HandoffBrief $brief, string $kind): int
    {
        $wave = Wave::query()->withoutGlobalScope(BelongsToAgencyScope::class)->find($brief->wave_id);
        if ($wave === null) {
            return 0;
        }
        $told = 0;
        foreach ($this->agencyRecipients($brief) as $user) {
            $this->notifications->notify(
                recipient: $user,
                type: NotificationType::HandoffAgencyAlert,
                subject: $brief,
                actor: null,
                data: ['kind' => $kind, 'brand_ulid' => $wave->brand->ulid, 'wave_ulid' => $wave->ulid],
            );
            $told++;
        }

        return $told;
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function toCreator(HandoffBrief $brief, NotificationType $type, ?User $actor, array $extra, ?string $mailKind): bool
    {
        $assignment = $brief->assignment()->withoutGlobalScopes()->first();
        $creator = $brief->creator()->first();
        $campaign = $assignment === null ? null : Campaign::query()->withoutGlobalScope(BelongsToAgencyScope::class)->find($assignment->campaign_id);
        $recipient = $creator?->user;

        if ($assignment === null || $creator === null || $campaign === null || ! $recipient instanceof User || $creator->isUnavailableToAgencies()) {
            return false;
        }

        if ($mailKind !== null && $recipient->email !== '' && $this->notifications->isEmailEnabled($recipient, $type)) {
            Mail::to($recipient->email)
                ->locale($recipient->mailLocale())
                ->queue(new HandoffBriefMail(
                    kind: $mailKind,
                    creatorName: $creator->display_name ?? $recipient->name,
                    campaignName: $campaign->name,
                    assignmentUlid: $assignment->ulid,
                ));
        }

        $this->notifications->notify(
            recipient: $recipient,
            type: $type,
            subject: $assignment,
            actor: $actor,
            data: ['campaign_name' => $campaign->name, 'assignment_ulid' => $assignment->ulid] + $extra,
        );

        return true;
    }

    /** @return list<User> */
    private function agencyRecipients(HandoffBrief $brief): array
    {
        if ($brief->sent_by_user_id !== null) {
            $sender = User::query()->find($brief->sent_by_user_id);
            $stillIn = $sender !== null && AgencyMembership::query()->withoutGlobalScope(BelongsToAgencyScope::class)
                ->where('agency_id', $brief->agency_id)->where('user_id', $sender->id)->whereNotNull('accepted_at')->whereNull('deleted_at')
                ->whereIn('role', [AgencyRole::AgencyAdmin->value, AgencyRole::AgencyManager->value])->exists();
            if ($stillIn) {
                return [$sender];
            }
        }

        $ids = AgencyMembership::query()->withoutGlobalScope(BelongsToAgencyScope::class)
            ->where('agency_id', $brief->agency_id)->where('role', AgencyRole::AgencyAdmin->value)->whereNotNull('accepted_at')->whereNull('deleted_at')
            ->pluck('user_id')->all();

        return array_values(User::query()->whereIn('id', $ids)->get()->all());
    }
}
