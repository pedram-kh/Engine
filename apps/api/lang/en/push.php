<?php

declare(strict_types=1);

// AH-102 — mobile push copy for the creator app (14 eligible notification types).
//
// Keyed by the notification type's dotted value with `.` → `_`. Each type has a
// fixed `title` and an optional `body`. Privacy contract (Q6): NO message text,
// feedback, or rejection reason ever appears here or can reach a payload — the
// only dynamic parts are the allowlisted NAME placeholders (:campaign_name,
// :agency_name, :counterparty_name, :sender_name), injected untranslated and
// placed after a colon/dash/parenthesis so no inflection of a name is needed.
// If a body's name is missing at send time the body is dropped and the title
// alone is sent.
return [
    'assignment_invited' => [
        'title' => 'New campaign invitation',
        'body' => 'You\'ve been invited: :campaign_name',
    ],
    'assignment_invited_candidate' => [
        'title' => 'Invitation as a candidate',
        'body' => 'Subject to the brand\'s approval: :campaign_name',
    ],
    'assignment_not_selected' => [
        'title' => 'Campaign update',
        'body' => 'Not selected for this campaign: :campaign_name',
    ],
    'assignment_revision_requested' => [
        'title' => 'Revisions requested',
        'body' => 'Changes requested on your draft: :campaign_name',
    ],
    'assignment_draft_approved' => [
        'title' => 'Draft approved',
        'body' => 'Your draft was approved: :campaign_name',
    ],
    'assignment_draft_rejected' => [
        'title' => 'Draft rejected',
        'body' => 'Your draft was rejected: :campaign_name',
    ],
    'assignment_completed_on_approval' => [
        'title' => 'Campaign completed',
        'body' => 'Completed: :campaign_name',
    ],
    'assignment_offer_edited' => [
        'title' => 'Offer updated',
        'body' => 'The offer for :campaign_name was updated',
    ],
    'assignment_manually_verified' => [
        'title' => 'Post verified',
        'body' => 'Your post was verified: :campaign_name',
    ],
    'message_received_by_creator' => [
        'title' => 'New message',
        'body' => 'From :sender_name — :campaign_name',
    ],
    'message_relationship_received_by_creator' => [
        'title' => 'New message',
        'body' => 'From :sender_name (:agency_name)',
    ],
    'campaign_application_accepted' => [
        'title' => 'Application accepted',
        'body' => 'Accepted by :agency_name — :campaign_name',
    ],
    'campaign_job_posted' => [
        'title' => 'New campaign available',
        'body' => 'New from :agency_name: :campaign_name',
    ],
    'creator_approved' => [
        'title' => 'You\'re approved',
        'body' => 'Your creator account was approved. Open the app to get started.',
    ],
    'creator_rejected' => [
        'title' => 'Update on your application',
        'body' => 'Open the app to see the details.',
    ],
    'agency_creator_relation_admin_connected' => [
        'title' => 'Connected to an agency',
        'body' => 'You\'re now connected: :agency_name',
    ],
    'agency_creator_relation_disconnected' => [
        'title' => 'Agency connection ended',
        'body' => 'Connection ended: :counterparty_name',
    ],
    'handoff_brief_sent' => [
        'title' => 'Your brief is ready',
        'body' => 'Open your brief: :campaign_name',
    ],
    'handoff_brief_updated' => [
        'title' => 'Your brief was updated',
        'body' => 'Take a look: :campaign_name',
    ],
    'handoff_reminder_sent' => [
        'title' => 'Reminder',
        'body' => 'Open your brief: :campaign_name',
    ],
    'handoff_reminder_sent_ack' => [
        'title' => 'Acknowledge your brief by tomorrow',
        'body' => 'Open your brief: :campaign_name',
    ],
    'handoff_reminder_sent_film' => [
        'title' => 'Filming is due tomorrow',
        'body' => 'Open your brief: :campaign_name',
    ],
    'handoff_reminder_sent_upload' => [
        'title' => 'Upload is due tomorrow',
        'body' => 'Open your brief: :campaign_name',
    ],
    'handoff_ack_overdue' => [
        'title' => 'Please acknowledge your brief',
        'body' => 'The date has passed: :campaign_name',
    ],
    'handoff_footage_creator' => [
        'title' => 'Your footage',
        'body' => 'Open your brief: :campaign_name',
    ],
    'handoff_footage_creator_refilm' => [
        'title' => 'Please re-film a clip',
        'body' => 'Open your brief: :campaign_name',
    ],
    'handoff_footage_creator_approved' => [
        'title' => 'Your footage is approved',
        'body' => 'Thank you: :campaign_name',
    ],
    'handoff_footage_creator_film_passed' => [
        'title' => 'The film-by date has passed',
        'body' => 'Open your brief: :campaign_name',
    ],
    'handoff_footage_creator_upload_passed' => [
        'title' => 'The upload-by date has passed',
        'body' => 'Open your brief: :campaign_name',
    ],
];
