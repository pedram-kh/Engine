<?php

declare(strict_types=1);

return [
    'system' => [
        'assignment' => [
            'contracted' => 'Ugovor je potpisan — produkcija može početi.',
            'contracted_without_contract' => 'Produkcija može početi.',
            'contracted_as_candidate' => 'Prihvaćeno kao kandidat, uz odobrenje brenda.',
            'draft_submitted' => 'Nacrt je poslan na pregled.',
            'draft_approved' => 'Nacrt je odobren.',
            'revision_requested' => 'Zatražene su revizije nacrta.',
            'draft_rejected' => 'Nacrt je odbijen.',
            'posted_by_creator' => 'Kreator je označio sadržaj kao objavljeno.',
            'live_verified' => 'Živa objava je verificirana.',
            'manually_verified' => 'Objava je ručno verificirana.',
            'resubmit_requested' => 'Zatraženo je ponovo slanje.',
            'payment_released' => 'Plaćanje je otpušteno.',
        ],
    ],

    'digest' => [
        'subject' => 'Imate nepročitane poruke',
        'greeting' => 'Pozdrav, :name,',
        'intro' => 'Imate :count nepročitanu/e poruku/e u :threads razgovorima.',
        'cta' => 'Otvori poruke',
        'thread_line' => ':campaign s :counterparty — :count nepročitano/a',
        'unknown_campaign' => 'kampanja',
        'unknown_counterparty' => 'netko',
    ],

    'new_message' => [
        'subject_campaign' => 'Nova poruka o :counterparty',
        'subject_relationship' => 'Nova poruka od :counterparty',
        'greeting' => 'Pozdrav, :name,',
        'body_campaign' => ':sender vam je poslao/la novu poruku o ":counterparty".',
        'body_relationship' => ':sender iz :counterparty vam je poslao/la novu poruku.',
        'cta' => 'Otvori razgovor',
    ],

    // PL-6.1 (P2): the agency may not write to a creator who has not been told yet.
    'creator_not_revealed' => 'Ovom kreatoru još nije rečeno. Čut će od vas kada se pošalje brief ili kada mu kažete da nije odabran.',
];
