<?php

declare(strict_types=1);

return [
    'system' => [
        'assignment' => [
            'contracted' => 'Smlouva byla podepsána — výroba může začít.',
            'contracted_without_contract' => 'Výroba může začít.',
            'contracted_as_candidate' => 'Přijato jako kandidát, podléhá schválení značky.',
            'draft_submitted' => 'Byl odeslán návrh k posouzení.',
            'draft_approved' => 'Návrh byl schválen.',
            'revision_requested' => 'Byly požadovány revize návrhu.',
            'draft_rejected' => 'Návrh byl zamítnut.',
            'posted_by_creator' => 'Tvůrce označil obsah jako zveřejněný.',
            'live_verified' => 'Živý příspěvek byl ověřen.',
            'manually_verified' => 'Příspěvek byl ověřen ručně.',
            'resubmit_requested' => 'Bylo požadováno opětovné odeslání.',
            'payment_released' => 'Platba byla uvolněna.',
        ],
    ],

    'digest' => [
        'subject' => 'Máte nepřečtené zprávy',
        'greeting' => 'Dobrý den, :name,',
        'intro' => 'Máte :count nepřečtenou/é zprávu/y v :threads konverzaci/ích.',
        'cta' => 'Otevřít zprávy',
        'thread_line' => ':campaign s :counterparty — :count nepřečtená/é',
        'unknown_campaign' => 'kampaň',
        'unknown_counterparty' => 'někdo',
    ],

    'new_message' => [
        'subject_campaign' => 'Nová zpráva ohledně :counterparty',
        'subject_relationship' => 'Nová zpráva od :counterparty',
        'greeting' => 'Dobrý den, :name,',
        'body_campaign' => ':sender vám poslal(a) novou zprávu ohledně ":counterparty".',
        'body_relationship' => ':sender z :counterparty vám poslal(a) novou zprávu.',
        'cta' => 'Otevřít konverzaci',
    ],

    // PL-6.1 (P2): the agency may not write to a creator who has not been told yet.
    'creator_not_revealed' => 'Tomuto tvůrci to ještě nebylo sděleno. Dozví se to od vás, až bude odeslán brief nebo až mu oznámíte, že nebyl vybrán.',
];
