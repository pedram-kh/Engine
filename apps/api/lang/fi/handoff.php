<?php

declare(strict_types=1);

// PL-6.2: the two mails of the hand-off ("brief received", "overdue"). No script text, date, note or reason is ever put in them.
return [
    'brief_sent' => [
        'subject' => 'Briiffisi on valmis: :campaign',
        'body' => 'Briiffisi kampanjaa :campaign varten on valmis. Avaa se ja kerro meille, että olet nähnyt sen.',
    ],
    'ack_overdue' => [
        'subject' => 'Vahvista briiffisi: :campaign',
        'body' => 'Päivämäärä, johon mennessä briiffisi piti vahvistaa (:campaign), on mennyt. Avaa se ja vahvista se tai kerro toimistolle, jos et voi osallistua.',
    ],
    'cta' => 'Avaa briiffi',
];
