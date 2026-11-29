<?php

declare(strict_types=1);

return [
    'invitation' => [
        'subject' => 'Du kannst jetzt :brand auf Catalyst sehen',
        'greeting' => 'Hallo,',
        'body' => ':agency hat dir Zugang zum Portal von :brand auf Catalyst gegeben. Hier teilt das Team seine Arbeit mit dir.',
        'cta' => 'Portal öffnen',
        'how' => 'Öffne zum Anmelden das Portal und gib diese E-Mail-Adresse ein. Wir senden dir jedes Mal einen Code.',
        'ignore' => 'Falls du das nicht erwartet hast, ignoriere diese E-Mail. Es passiert nichts, solange du das Portal nicht öffnest und dich anmeldest.',
    ],
    'code' => [
        'subject' => 'Dein Anmeldecode für :brand',
        'intro' => 'Dein Code lautet:',
        'expiry' => 'Er gilt :minutes Minuten und nur einmal. Wenn du ihn nicht angefordert hast, ignoriere diese E-Mail: Ohne den Code kann sich niemand anmelden.',
    ],
    'work_ready' => [
        'subject' => 'Neue Arbeit für :brand wartet auf Catalyst auf dich',
        'body' => ':agency hat neue Arbeit für :brand auf Catalyst geteilt. Öffne das Portal, um sie anzusehen.',
    ],
];
