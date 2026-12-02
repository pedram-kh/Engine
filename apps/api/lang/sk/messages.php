<?php

declare(strict_types=1);

return [
    'system' => [
        'assignment' => [
            'contracted' => 'Zmluva bola podpísaná — produkcia môže začať.',
            'contracted_without_contract' => 'Produkcia môže začať.',
            'contracted_as_candidate' => 'Prijatý ako kandidát, s výhradou schválenia značky.',
            'draft_submitted' => 'Bol odoslaný návrh na posúdenie.',
            'draft_approved' => 'Návrh bol schválený.',
            'revision_requested' => 'Boli požadované revízie návrhu.',
            'draft_rejected' => 'Návrh bol zamietnutý.',
            'posted_by_creator' => 'Tvorca označil obsah ako zverejnený.',
            'live_verified' => 'Živý príspevok bol overený.',
            'manually_verified' => 'Príspevok bol overený ručne.',
            'resubmit_requested' => 'Bolo požadované opätovné odoslanie.',
            'payment_released' => 'Platba bola uvoľnená.',
        ],
    ],

    'digest' => [
        'subject' => 'Máte neprečítané správy',
        'greeting' => 'Dobrý deň, :name,',
        'intro' => 'Máte :count neprečítanú/é správu/y v :threads konverzácii/ách.',
        'cta' => 'Otvoriť správy',
        'thread_line' => ':campaign s :counterparty — :count neprečítaná/é',
        'unknown_campaign' => 'kampaň',
        'unknown_counterparty' => 'niekto',
    ],

    'new_message' => [
        'subject_campaign' => 'Nová správa o :counterparty',
        'subject_relationship' => 'Nová správa od :counterparty',
        'greeting' => 'Dobrý deň, :name,',
        'body_campaign' => ':sender vám poslal(a) novú správu o ":counterparty".',
        'body_relationship' => ':sender z :counterparty vám poslal(a) novú správu.',
        'cta' => 'Otvoriť konverzáciu',
    ],

    // PL-6.1 (P2): the agency may not write to a creator who has not been told yet.
    'creator_not_revealed' => 'Tomuto tvorcovi to ešte nebolo oznámené. Dozvie sa to od vás, keď sa odošle brief alebo keď mu oznámite, že nebol vybraný.',
];
