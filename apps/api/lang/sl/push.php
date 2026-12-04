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
        'title' => 'Novo vabilo v kampanjo',
        'body' => 'Prejeli ste vabilo: :campaign_name',
    ],
    'assignment_invited_candidate' => [
        'title' => 'Povabilo kot kandidat',
        'body' => 'S pridržkom odobritve blagovne znamke: :campaign_name',
    ],
    'assignment_not_selected' => [
        'title' => 'Novica o kampanji',
        'body' => 'Za to kampanjo niste bili izbrani: :campaign_name',
    ],
    'assignment_revision_requested' => [
        'title' => 'Zahtevani popravki',
        'body' => 'Zahtevane spremembe osnutka: :campaign_name',
    ],
    'assignment_draft_approved' => [
        'title' => 'Osnutek odobren',
        'body' => 'Vaš osnutek je odobren: :campaign_name',
    ],
    'assignment_draft_rejected' => [
        'title' => 'Osnutek zavrnjen',
        'body' => 'Vaš osnutek je zavrnjen: :campaign_name',
    ],
    'assignment_completed_on_approval' => [
        'title' => 'Kampanja zaključena',
        'body' => 'Zaključeno: :campaign_name',
    ],
    'assignment_offer_edited' => [
        'title' => 'Ponudba posodobljena',
        'body' => 'Ponudba za :campaign_name je bila posodobljena',
    ],
    'assignment_manually_verified' => [
        'title' => 'Objava preverjena',
        'body' => 'Vaša objava je preverjena: :campaign_name',
    ],
    'message_received_by_creator' => [
        'title' => 'Novo sporočilo',
        'body' => 'Od :sender_name — :campaign_name',
    ],
    'message_relationship_received_by_creator' => [
        'title' => 'Novo sporočilo',
        'body' => 'Od :sender_name (:agency_name)',
    ],
    'campaign_application_accepted' => [
        'title' => 'Prijava sprejeta',
        'body' => 'Sprejeto: :agency_name — :campaign_name',
    ],
    'campaign_job_posted' => [
        'title' => 'Na voljo je nova kampanja',
        'body' => 'Novo od :agency_name: :campaign_name',
    ],
    'creator_approved' => [
        'title' => 'Odobreni ste',
        'body' => 'Vaš ustvarjalski račun je odobren. Odprite aplikacijo in začnite.',
    ],
    'creator_rejected' => [
        'title' => 'Novice o vaši prijavi',
        'body' => 'Odprite aplikacijo za podrobnosti.',
    ],
    'agency_creator_relation_admin_connected' => [
        'title' => 'Povezani z agencijo',
        'body' => 'Povezava vzpostavljena: :agency_name',
    ],
    'agency_creator_relation_disconnected' => [
        'title' => 'Povezava z agencijo končana',
        'body' => 'Povezava končana: :counterparty_name',
    ],
    'handoff_brief_sent' => [
        'title' => 'Vaš brief je pripravljen',
        'body' => 'Odprite brief: :campaign_name',
    ],
    'handoff_brief_updated' => [
        'title' => 'Vaš brief je posodobljen',
        'body' => 'Oglejte si ga: :campaign_name',
    ],
    'handoff_reminder_sent' => [
        'title' => 'Opomnik',
        'body' => 'Odprite brief: :campaign_name',
    ],
    'handoff_reminder_sent_ack' => [
        'title' => 'Potrdite brief do jutri',
        'body' => 'Odprite brief: :campaign_name',
    ],
    'handoff_reminder_sent_film' => [
        'title' => 'Snemanje je do jutri',
        'body' => 'Odprite brief: :campaign_name',
    ],
    'handoff_reminder_sent_upload' => [
        'title' => 'Nalaganje je do jutri',
        'body' => 'Odprite brief: :campaign_name',
    ],
    'handoff_ack_overdue' => [
        'title' => 'Prosimo, potrdite svoj brief',
        'body' => 'Rok je potekel: :campaign_name',
    ],
    'handoff_footage_creator' => [
        'title' => 'Vaš posnetek',
        'body' => 'Odprite brief: :campaign_name',
    ],
    'handoff_footage_creator_refilm' => [
        'title' => 'Prosimo, ponovno posnemite klip',
        'body' => 'Odprite brief: :campaign_name',
    ],
    'handoff_footage_creator_approved' => [
        'title' => 'Vaš posnetek je odobren',
        'body' => 'Hvala: :campaign_name',
    ],
    'handoff_footage_creator_film_passed' => [
        'title' => 'Rok za snemanje je potekel',
        'body' => 'Odprite brief: :campaign_name',
    ],
    'handoff_footage_creator_upload_passed' => [
        'title' => 'Rok za nalaganje je potekel',
        'body' => 'Odprite brief: :campaign_name',
    ],
];
