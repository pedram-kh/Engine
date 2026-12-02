<?php

declare(strict_types=1);

return [
    'system' => [
        'assignment' => [
            'contracted' => 'Het contract is ondertekend — de productie kan beginnen.',
            'contracted_without_contract' => 'De productie kan beginnen.',
            'contracted_as_candidate' => 'Geaccepteerd als kandidaat, onder voorbehoud van goedkeuring door het merk.',
            'draft_submitted' => 'Een concept is ingediend ter beoordeling.',
            'draft_approved' => 'Het concept is goedgekeurd.',
            'revision_requested' => 'Er zijn wijzigingen gevraagd voor het concept.',
            'draft_rejected' => 'Het concept is afgewezen.',
            'posted_by_creator' => 'De creator heeft de content als geplaatst gemarkeerd.',
            'live_verified' => 'De live post is geverifieerd.',
            'manually_verified' => 'De post is handmatig geverifieerd.',
            'resubmit_requested' => 'Er is een herindienst gevraagd.',
            'payment_released' => 'De betaling is vrijgegeven.',
        ],
    ],

    'digest' => [
        'subject' => 'Je hebt ongelezen berichten',
        'greeting' => 'Hallo :name,',
        'intro' => 'Je hebt :count ongelezen bericht(en) in :threads gesprek(ken).',
        'cta' => 'Berichten openen',
        'thread_line' => ':campaign met :counterparty — :count ongelezen',
        'unknown_campaign' => 'een campagne',
        'unknown_counterparty' => 'iemand',
    ],

    'new_message' => [
        'subject_campaign' => 'Nieuw bericht over :counterparty',
        'subject_relationship' => 'Nieuw bericht van :counterparty',
        'greeting' => 'Hallo :name,',
        'body_campaign' => ':sender heeft je een nieuw bericht gestuurd over ":counterparty".',
        'body_relationship' => ':sender van :counterparty heeft je een nieuw bericht gestuurd.',
        'cta' => 'Open het gesprek',
    ],

    // PL-6.1 (P2): the agency may not write to a creator who has not been told yet.
    'creator_not_revealed' => 'Deze creator is nog niet op de hoogte gebracht. Je laat het hem weten wanneer de brief wordt verstuurd of wanneer je hem meedeelt dat hij niet is geselecteerd.',
];
