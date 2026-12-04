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
        'title' => 'Ny kampanjinbjudan',
        'body' => 'Du har blivit inbjuden: :campaign_name',
    ],
    'assignment_invited_candidate' => [
        'title' => 'Inbjudan som kandidat',
        'body' => 'Med förbehåll för varumärkets godkännande: :campaign_name',
    ],
    'assignment_not_selected' => [
        'title' => 'Kampanjbesked',
        'body' => 'Inte vald för den här kampanjen: :campaign_name',
    ],
    'assignment_revision_requested' => [
        'title' => 'Ändringar begärda',
        'body' => 'Ändringar begärda i ditt utkast: :campaign_name',
    ],
    'assignment_draft_approved' => [
        'title' => 'Utkast godkänt',
        'body' => 'Ditt utkast godkändes: :campaign_name',
    ],
    'assignment_draft_rejected' => [
        'title' => 'Utkast avvisat',
        'body' => 'Ditt utkast avvisades: :campaign_name',
    ],
    'assignment_completed_on_approval' => [
        'title' => 'Kampanj slutförd',
        'body' => 'Slutförd: :campaign_name',
    ],
    'assignment_offer_edited' => [
        'title' => 'Erbjudandet uppdaterat',
        'body' => 'Erbjudandet för :campaign_name har uppdaterats',
    ],
    'assignment_manually_verified' => [
        'title' => 'Inlägg verifierat',
        'body' => 'Ditt inlägg har verifierats: :campaign_name',
    ],
    'message_received_by_creator' => [
        'title' => 'Nytt meddelande',
        'body' => 'Från :sender_name — :campaign_name',
    ],
    'message_relationship_received_by_creator' => [
        'title' => 'Nytt meddelande',
        'body' => 'Från :sender_name (:agency_name)',
    ],
    'campaign_application_accepted' => [
        'title' => 'Ansökan godkänd',
        'body' => 'Godkänd av :agency_name — :campaign_name',
    ],
    'campaign_job_posted' => [
        'title' => 'Ny kampanj tillgänglig',
        'body' => 'Nytt från :agency_name: :campaign_name',
    ],
    'creator_approved' => [
        'title' => 'Du är godkänd',
        'body' => 'Ditt kreatörskonto har godkänts. Öppna appen för att komma igång.',
    ],
    'creator_rejected' => [
        'title' => 'Uppdatering om din ansökan',
        'body' => 'Öppna appen för att se detaljerna.',
    ],
    'agency_creator_relation_admin_connected' => [
        'title' => 'Ansluten till en byrå',
        'body' => 'Du är nu ansluten: :agency_name',
    ],
    'agency_creator_relation_disconnected' => [
        'title' => 'Byråanslutning avslutad',
        'body' => 'Anslutning avslutad: :counterparty_name',
    ],
    'handoff_brief_sent' => [
        'title' => 'Din brief är klar',
        'body' => 'Öppna din brief: :campaign_name',
    ],
    'handoff_brief_updated' => [
        'title' => 'Din brief har uppdaterats',
        'body' => 'Ta en titt: :campaign_name',
    ],
    'handoff_reminder_sent' => [
        'title' => 'Påminnelse',
        'body' => 'Öppna din brief: :campaign_name',
    ],
    'handoff_reminder_sent_ack' => [
        'title' => 'Bekräfta din brief senast imorgon',
        'body' => 'Öppna din brief: :campaign_name',
    ],
    'handoff_reminder_sent_film' => [
        'title' => 'Filmningen ska vara klar imorgon',
        'body' => 'Öppna din brief: :campaign_name',
    ],
    'handoff_reminder_sent_upload' => [
        'title' => 'Uppladdningen ska vara klar imorgon',
        'body' => 'Öppna din brief: :campaign_name',
    ],
    'handoff_ack_overdue' => [
        'title' => 'Bekräfta din brief',
        'body' => 'Datumet har passerat: :campaign_name',
    ],
    'handoff_footage_creator' => [
        'title' => 'Ditt material',
        'body' => 'Öppna din brief: :campaign_name',
    ],
    'handoff_footage_creator_refilm' => [
        'title' => 'Filma om ett klipp',
        'body' => 'Öppna din brief: :campaign_name',
    ],
    'handoff_footage_creator_approved' => [
        'title' => 'Ditt material är godkänt',
        'body' => 'Tack: :campaign_name',
    ],
    'handoff_footage_creator_film_passed' => [
        'title' => 'Inspelningsdatumet har passerat',
        'body' => 'Öppna din brief: :campaign_name',
    ],
    'handoff_footage_creator_upload_passed' => [
        'title' => 'Uppladdningsdatumet har passerat',
        'body' => 'Öppna din brief: :campaign_name',
    ],
];
