<?php

declare(strict_types=1);

return [
    'system' => [
        'assignment' => [
            'contracted' => 'Kontraktet signerades — produktion kan börja.',
            'contracted_without_contract' => 'Produktion kan börja.',
            'contracted_as_candidate' => 'Godkänd som kandidat, med förbehåll för varumärkets godkännande.',
            'draft_submitted' => 'Ett utkast skickades in för granskning.',
            'draft_approved' => 'Utkastet godkändes.',
            'revision_requested' => 'Revisioner begärdes för utkastet.',
            'draft_rejected' => 'Utkastet avvisades.',
            'posted_by_creator' => 'Creatorn markerade innehållet som publicerat.',
            'live_verified' => 'Det live-publicerade inlägget verifierades.',
            'manually_verified' => 'Inlägget verifierades manuellt.',
            'resubmit_requested' => 'En ny inlämning begärdes.',
            'payment_released' => 'Betalning släpptes.',
        ],
    ],

    'digest' => [
        'subject' => 'Du har olästa meddelanden',
        'greeting' => 'Hej :name,',
        'intro' => 'Du har :count oläst/a meddelande/n i :threads konversation/er.',
        'cta' => 'Öppna dina meddelanden',
        'thread_line' => ':campaign med :counterparty — :count oläst/a',
        'unknown_campaign' => 'en kampanj',
        'unknown_counterparty' => 'någon',
    ],

    'new_message' => [
        'subject_campaign' => 'Nytt meddelande om :counterparty',
        'subject_relationship' => 'Nytt meddelande från :counterparty',
        'greeting' => 'Hej :name,',
        'body_campaign' => ':sender har skickat dig ett nytt meddelande om ":counterparty".',
        'body_relationship' => ':sender hos :counterparty har skickat dig ett nytt meddelande.',
        'cta' => 'Öppna konversationen',
    ],

    // PL-6.1 (P2): the agency may not write to a creator who has not been told yet.
    'creator_not_revealed' => 'Den här skaparen har inte fått veta ännu. De hör av dig när briefen skickas eller när du berättar att de inte valdes.',
];
