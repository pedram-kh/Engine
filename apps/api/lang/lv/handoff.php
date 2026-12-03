<?php

declare(strict_types=1);

// PL-6.2: the two mails of the hand-off ("brief received", "overdue"). No script text, date, note or reason is ever put in them.
return [
    'brief_sent' => [
        'subject' => 'Jūsu brīfs ir gatavs: :campaign',
        'body' => 'Jūsu brīfs kampaņai :campaign ir gatavs. Atveriet to un dodiet mums ziņu, ka esat to redzējis.',
    ],
    'ack_overdue' => [
        'subject' => 'Lūdzu, apstipriniet brīfu: :campaign',
        'body' => 'Kampaņas :campaign brīfa apstiprināšanas termiņš ir beidzies. Atveriet to un apstipriniet vai paziņojiet aģentūrai, ja nevarat piedalīties.',
    ],
    'cta' => 'Atvērt brīfu',
];
