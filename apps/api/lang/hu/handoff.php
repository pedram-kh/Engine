<?php

declare(strict_types=1);

// PL-6.2: the two mails of the hand-off ("brief received", "overdue"). No script text, date, note or reason is ever put in them.
return [
    'brief_sent' => [
        'subject' => 'A briefed elkészült: :campaign',
        'body' => 'A(z) :campaign kampányhoz tartozó briefed elkészült. Nyisd meg, és jelezd, hogy láttad.',
    ],
    'ack_overdue' => [
        'subject' => 'Kérjük, erősítsd meg a briefet: :campaign',
        'body' => 'A(z) :campaign briefjének megerősítési határideje lejárt. Nyisd meg és erősítsd meg, vagy szólj az ügynökségnek, ha nem tudsz részt venni.',
    ],
    'cta' => 'Brief megnyitása',
];
