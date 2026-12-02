<?php

declare(strict_types=1);

return [
    'system' => [
        'assignment' => [
            'contracted' => 'Umowa została podpisana — można rozpocząć produkcję.',
            'contracted_without_contract' => 'Można rozpocząć produkcję.',
            'contracted_as_candidate' => 'Przyjęto jako kandydata, z zastrzeżeniem akceptacji marki.',
            'draft_submitted' => 'Szkic został przesłany do recenzji.',
            'draft_approved' => 'Szkic został zatwierdzony.',
            'revision_requested' => 'Zażądano poprawek szkicu.',
            'draft_rejected' => 'Szkic został odrzucony.',
            'posted_by_creator' => 'Twórca oznaczył treść jako opublikowaną.',
            'live_verified' => 'Aktywny post został zweryfikowany.',
            'manually_verified' => 'Post został zweryfikowany ręcznie.',
            'resubmit_requested' => 'Zażądano ponownego przesłania.',
            'payment_released' => 'Płatność została zwolniona.',
        ],
    ],

    'digest' => [
        'subject' => 'Masz nieprzeczytane wiadomości',
        'greeting' => 'Cześć, :name,',
        'intro' => 'Masz :count nieprzeczytaną/e wiadomość/i w :threads rozmowie/ach.',
        'cta' => 'Otwórz wiadomości',
        'thread_line' => ':campaign z :counterparty — :count nieprzeczytana/e',
        'unknown_campaign' => 'kampanię',
        'unknown_counterparty' => 'ktoś',
    ],

    'new_message' => [
        'subject_campaign' => 'Nowa wiadomość dotycząca :counterparty',
        'subject_relationship' => 'Nowa wiadomość od :counterparty',
        'greeting' => 'Cześć, :name,',
        'body_campaign' => ':sender wysłał(a) Ci nową wiadomość dotyczącą ":counterparty".',
        'body_relationship' => ':sender z :counterparty wysłał(a) Ci nową wiadomość.',
        'cta' => 'Otwórz rozmowę',
    ],

    // PL-6.1 (P2): the agency may not write to a creator who has not been told yet.
    'creator_not_revealed' => 'Ten twórca nie został jeszcze poinformowany. Usłyszy od Ciebie, gdy zostanie wysłany brief lub gdy powiesz mu, że nie został wybrany.',
];
