<?php

declare(strict_types=1);

return [
    'system' => [
        'assignment' => [
            'contracted' => 'Der Vertrag wurde unterzeichnet – die Produktion kann beginnen.',
            'contracted_without_contract' => 'Die Produktion kann beginnen.',
            'contracted_as_candidate' => 'Als Kandidat/in angenommen, vorbehaltlich der Freigabe durch die Marke.',
            'draft_submitted' => 'Ein Entwurf wurde zur Überprüfung eingereicht.',
            'draft_approved' => 'Der Entwurf wurde genehmigt.',
            'revision_requested' => 'Überarbeitungen des Entwurfs wurden angefordert.',
            'draft_rejected' => 'Der Entwurf wurde abgelehnt.',
            'posted_by_creator' => 'Der Creator hat den Inhalt als veröffentlicht markiert.',
            'live_verified' => 'Der Live-Post wurde verifiziert.',
            'manually_verified' => 'Der Post wurde manuell verifiziert.',
            'resubmit_requested' => 'Eine erneute Einreichung wurde angefordert.',
            'payment_released' => 'Die Zahlung wurde freigegeben.',
        ],
    ],

    'digest' => [
        'subject' => 'Du hast ungelesene Nachrichten',
        'greeting' => 'Hallo :name,',
        'intro' => 'Du hast :count ungelesene Nachricht(en) in :threads Unterhaltung(en).',
        'cta' => 'Nachrichten öffnen',
        'thread_line' => ':campaign mit :counterparty – :count ungelesen',
        'unknown_campaign' => 'einer Kampagne',
        'unknown_counterparty' => 'jemandem',
    ],

    'new_message' => [
        'subject_campaign' => 'Neue Nachricht zu :counterparty',
        'subject_relationship' => 'Neue Nachricht von :counterparty',
        'greeting' => 'Hallo :name,',
        'body_campaign' => ':sender hat dir eine neue Nachricht zu ":counterparty" geschickt.',
        'body_relationship' => ':sender von :counterparty hat dir eine neue Nachricht geschickt.',
        'cta' => 'Unterhaltung öffnen',
    ],

    // PL-6.1 (P2): the agency may not write to a creator who has not been told yet.
    'creator_not_revealed' => 'Diese Person wurde noch nicht informiert. Sie hört von Ihnen, wenn das Briefing gesendet wird oder wenn Sie ihr mitteilen, dass sie nicht ausgewählt wurde.',
];
