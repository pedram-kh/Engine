<?php

declare(strict_types=1);

// PL-6.2: the two mails of the hand-off ("brief received", "overdue"). No script text, date, note or reason is ever put in them.
return [
    'brief_sent' => [
        'subject' => 'Vaš brief je spreman: :campaign',
        'body' => 'Vaš brief za :campaign je spreman. Otvorite ga i javite nam da ste ga vidjeli.',
    ],
    'ack_overdue' => [
        'subject' => 'Molimo potvrdite svoj brief: :campaign',
        'body' => 'Rok za potvrdu briefa za :campaign je istekao. Otvorite ga i potvrdite ili obavijestite agenciju ako ne možete sudjelovati.',
    ],
    'cta' => 'Otvori brief',
];
