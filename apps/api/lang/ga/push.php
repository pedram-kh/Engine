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
        'title' => 'Cuireadh nua chuig feachtas',
        'body' => 'Tugadh cuireadh duit: :campaign_name',
    ],
    'assignment_invited_candidate' => [
        'title' => 'Cuireadh mar iarrthóir',
        'body' => 'Faoi réir cheadú an bhranda: :campaign_name',
    ],
    'assignment_not_selected' => [
        'title' => 'Nuashonrú feachtais',
        'body' => 'Níor roghnaíodh don fheachtas seo: :campaign_name',
    ],
    'assignment_revision_requested' => [
        'title' => 'Athruithe iarrtha',
        'body' => 'Iarradh athruithe ar do dhréacht: :campaign_name',
    ],
    'assignment_draft_approved' => [
        'title' => 'Dréacht ceadaithe',
        'body' => 'Ceadaíodh do dhréacht: :campaign_name',
    ],
    'assignment_draft_rejected' => [
        'title' => 'Dréacht diúltaithe',
        'body' => 'Diúltaíodh do dhréacht: :campaign_name',
    ],
    'assignment_completed_on_approval' => [
        'title' => 'Feachtas críochnaithe',
        'body' => 'Críochnaithe: :campaign_name',
    ],
    'assignment_offer_edited' => [
        'title' => 'Tairiscint nuashonraithe',
        'body' => 'Nuashonraíodh an tairiscint do :campaign_name',
    ],
    'assignment_manually_verified' => [
        'title' => 'Postáil fíoraithe',
        'body' => 'Fíoraíodh do phostáil: :campaign_name',
    ],
    'message_received_by_creator' => [
        'title' => 'Teachtaireacht nua',
        'body' => 'Ó :sender_name — :campaign_name',
    ],
    'message_relationship_received_by_creator' => [
        'title' => 'Teachtaireacht nua',
        'body' => 'Ó :sender_name (:agency_name)',
    ],
    'campaign_application_accepted' => [
        'title' => 'Iarratas glactha',
        'body' => 'Glactha ag :agency_name — :campaign_name',
    ],
    'campaign_job_posted' => [
        'title' => 'Feachtas nua ar fáil',
        'body' => 'Nua ó :agency_name: :campaign_name',
    ],
    'creator_approved' => [
        'title' => 'Ceadaíodh thú',
        'body' => 'Ceadaíodh do chuntas cruthaitheora. Oscail an aip chun tús a chur leis.',
    ],
    'creator_rejected' => [
        'title' => 'Nuashonrú ar d\'iarratas',
        'body' => 'Oscail an aip chun na sonraí a fheiceáil.',
    ],
    'agency_creator_relation_admin_connected' => [
        'title' => 'Ceangailte le gníomhaireacht',
        'body' => 'Tá tú ceangailte anois: :agency_name',
    ],
    'agency_creator_relation_disconnected' => [
        'title' => 'Ceangal gníomhaireachta críochnaithe',
        'body' => 'Ceangal críochnaithe: :counterparty_name',
    ],
    'handoff_brief_sent' => [
        'title' => 'Tá do bhriefing réidh',
        'body' => 'Oscail do bhriefing: :campaign_name',
    ],
    'handoff_brief_updated' => [
        'title' => 'Nuashonraíodh do bhriefing',
        'body' => 'Tabhair súil air: :campaign_name',
    ],
    'handoff_reminder_sent' => [
        'title' => 'Meabhrúchán',
        'body' => 'Oscail do bhriefing: :campaign_name',
    ],
    'handoff_reminder_sent_ack' => [
        'title' => 'Deimhnigh do bhriefing roimh amárach',
        'body' => 'Oscail do bhriefing: :campaign_name',
    ],
    'handoff_reminder_sent_film' => [
        'title' => 'Tá an scannánú dlite amárach',
        'body' => 'Oscail do bhriefing: :campaign_name',
    ],
    'handoff_reminder_sent_upload' => [
        'title' => 'Tá an uaslódáil dlite amárach',
        'body' => 'Oscail do bhriefing: :campaign_name',
    ],
    'handoff_ack_overdue' => [
        'title' => 'Deimhnigh do bhriefing le do thoil',
        'body' => 'Tá an dáta imithe: :campaign_name',
    ],
    'handoff_footage_creator' => [
        'title' => 'Do scannáin',
        'body' => 'Oscail do bhriefing: :campaign_name',
    ],
    'handoff_footage_creator_refilm' => [
        'title' => 'Athscannáin clip, le do thoil',
        'body' => 'Oscail do bhriefing: :campaign_name',
    ],
    'handoff_footage_creator_approved' => [
        'title' => 'Tá do scannáin formheasta',
        'body' => 'Go raibh maith agat: :campaign_name',
    ],
    'handoff_footage_creator_film_passed' => [
        'title' => 'Tá dáta an scannánaithe imithe',
        'body' => 'Oscail do bhriefing: :campaign_name',
    ],
    'handoff_footage_creator_upload_passed' => [
        'title' => 'Tá dáta an uaslódála imithe',
        'body' => 'Oscail do bhriefing: :campaign_name',
    ],
];
