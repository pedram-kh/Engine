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
        'title' => 'Neue Kampagneneinladung',
        'body' => 'Du wurdest eingeladen: :campaign_name',
    ],
    'assignment_invited_candidate' => [
        'title' => 'Einladung als Kandidat/in',
        'body' => 'Vorbehaltlich der Freigabe durch die Marke: :campaign_name',
    ],
    'assignment_not_selected' => [
        'title' => 'Kampagnen-Update',
        'body' => 'Für diese Kampagne nicht ausgewählt: :campaign_name',
    ],
    'assignment_revision_requested' => [
        'title' => 'Überarbeitung angefordert',
        'body' => 'Änderungen an deinem Entwurf angefordert: :campaign_name',
    ],
    'assignment_draft_approved' => [
        'title' => 'Entwurf genehmigt',
        'body' => 'Dein Entwurf wurde genehmigt: :campaign_name',
    ],
    'assignment_draft_rejected' => [
        'title' => 'Entwurf abgelehnt',
        'body' => 'Dein Entwurf wurde abgelehnt: :campaign_name',
    ],
    'assignment_completed_on_approval' => [
        'title' => 'Kampagne abgeschlossen',
        'body' => 'Abgeschlossen: :campaign_name',
    ],
    'assignment_offer_edited' => [
        'title' => 'Angebot aktualisiert',
        'body' => 'Das Angebot für :campaign_name wurde aktualisiert',
    ],
    'assignment_manually_verified' => [
        'title' => 'Beitrag verifiziert',
        'body' => 'Dein Beitrag wurde verifiziert: :campaign_name',
    ],
    'message_received_by_creator' => [
        'title' => 'Neue Nachricht',
        'body' => 'Von :sender_name — :campaign_name',
    ],
    'message_relationship_received_by_creator' => [
        'title' => 'Neue Nachricht',
        'body' => 'Von :sender_name (:agency_name)',
    ],
    'campaign_application_accepted' => [
        'title' => 'Bewerbung angenommen',
        'body' => 'Angenommen von :agency_name — :campaign_name',
    ],
    'campaign_job_posted' => [
        'title' => 'Neue Kampagne verfügbar',
        'body' => 'Neu von :agency_name: :campaign_name',
    ],
    'creator_approved' => [
        'title' => 'Du bist freigeschaltet',
        'body' => 'Dein Creator-Konto wurde genehmigt. Öffne die App, um loszulegen.',
    ],
    'creator_rejected' => [
        'title' => 'Neuigkeiten zu deiner Bewerbung',
        'body' => 'Öffne die App, um die Details zu sehen.',
    ],
    'agency_creator_relation_admin_connected' => [
        'title' => 'Mit einer Agentur verbunden',
        'body' => 'Du bist jetzt verbunden: :agency_name',
    ],
    'agency_creator_relation_disconnected' => [
        'title' => 'Agenturverbindung beendet',
        'body' => 'Verbindung beendet: :counterparty_name',
    ],
    'handoff_brief_sent' => [
        'title' => 'Dein Briefing ist bereit',
        'body' => 'Briefing öffnen: :campaign_name',
    ],
    'handoff_brief_updated' => [
        'title' => 'Dein Briefing wurde aktualisiert',
        'body' => 'Sieh es dir an: :campaign_name',
    ],
    'handoff_reminder_sent' => [
        'title' => 'Erinnerung',
        'body' => 'Briefing öffnen: :campaign_name',
    ],
    'handoff_reminder_sent_ack' => [
        'title' => 'Bestätige dein Briefing bis morgen',
        'body' => 'Briefing öffnen: :campaign_name',
    ],
    'handoff_reminder_sent_film' => [
        'title' => 'Der Dreh ist morgen fällig',
        'body' => 'Briefing öffnen: :campaign_name',
    ],
    'handoff_reminder_sent_upload' => [
        'title' => 'Der Upload ist morgen fällig',
        'body' => 'Briefing öffnen: :campaign_name',
    ],
    'handoff_ack_overdue' => [
        'title' => 'Bitte bestätige dein Briefing',
        'body' => 'Das Datum ist verstrichen: :campaign_name',
    ],
    'handoff_footage_creator' => [
        'title' => 'Dein Footage',
        'body' => 'Briefing öffnen: :campaign_name',
    ],
    'handoff_footage_creator_refilm' => [
        'title' => 'Bitte filme einen Clip neu',
        'body' => 'Briefing öffnen: :campaign_name',
    ],
    'handoff_footage_creator_approved' => [
        'title' => 'Dein Footage ist freigegeben',
        'body' => 'Danke: :campaign_name',
    ],
    'handoff_footage_creator_film_passed' => [
        'title' => 'Das Dreh-Datum ist verstrichen',
        'body' => 'Briefing öffnen: :campaign_name',
    ],
    'handoff_footage_creator_upload_passed' => [
        'title' => 'Das Upload-Datum ist verstrichen',
        'body' => 'Briefing öffnen: :campaign_name',
    ],
];
