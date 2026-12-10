<?php

declare(strict_types=1);

// PL-8 Stage 1 Part 2 (plan §9): machine-written translation of lang/en/client_ads.php.
return [
    'ads_ready' => [
        'subject' => ':agency har skickat annonser för granskning',
        'body' => ':agency har skickat annonser för granskning i paketet ”:batch”. Öppna portalen för att titta, kommentera och bestämma.',
        'cta' => 'Granska annonserna',
    ],
    'ads_updated' => [
        'subject' => 'Uppdaterade annonser väntar på granskning',
        'body' => 'Uppdaterade annonser väntar på granskning i paketet ”:batch”. Öppna portalen för att titta på de nya versionerna.',
    ],
    'count' => 'Annonser att granska: :count',
    'feedback' => [
        'subject' => ':brand har skickat återkoppling om :batch',
        'body' => ':brand har skickat återkoppling om paketet ”:batch”: :approved godkända, :changes med begärda ändringar.',
        'cta' => 'Öppna återkopplingen',
    ],
    'editor_line' => 'Den här omgången innehåller återkoppling från kunden.',
];
