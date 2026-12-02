<?php

declare(strict_types=1);

namespace App\Modules\Campaigns\Services;

use App\Modules\Campaigns\Mail\NotSelectedMail;
use App\Modules\Campaigns\Models\CampaignAssignment;
use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Enums\NotificationType;
use App\Modules\Notifications\Services\NotificationService;
use Illuminate\Support\Facades\Mail;

/**
 * PL-6.1 ruling 9 / R-F: the one message a creator gets when the agency says "not selected": in-app, mail, push (the push leg rides
 * the notification row, as for every creator type). Sent AFTER the database commit, by the caller; nothing is sent when the ending
 * failed. The data bag holds the campaign name and the assignment ulid, nothing else: not the note, not how the creator got in.
 *
 * Returns whether the creator was told. A creator who is scheduled for deletion, in an erasure claim or erased is told nothing (the
 * same rule as every creator notice since AH-104b-del), and a creator without an account address gets no mail.
 */
final class AssignmentNotSelectedNotifier
{
    public function __construct(private readonly NotificationService $notifications) {}

    public function notify(CampaignAssignment $assignment, ?User $actor): bool
    {
        $creator = $assignment->creator;
        $campaign = $assignment->campaign;
        $recipient = $creator?->user;

        if ($creator === null || $campaign === null || ! $recipient instanceof User || $creator->isUnavailableToAgencies()) {
            return false;
        }

        if ($recipient->email !== '' && $this->notifications->isEmailEnabled($recipient, NotificationType::AssignmentNotSelected)) {
            Mail::to($recipient->email)
                ->locale($recipient->mailLocale())
                ->queue(new NotSelectedMail(
                    creatorName: $creator->display_name ?? $recipient->name,
                    campaignName: $campaign->name,
                    assignmentUlid: $assignment->ulid,
                ));
        }

        $this->notifications->notify(
            recipient: $recipient,
            type: NotificationType::AssignmentNotSelected,
            subject: $assignment,
            actor: $actor,
            data: [
                'campaign_name' => $campaign->name,
                'assignment_ulid' => $assignment->ulid,
            ],
        );

        return true;
    }
}
