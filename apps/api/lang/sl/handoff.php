<?php

declare(strict_types=1);

// PL-6.2: the two mails of the hand-off ("brief received", "overdue"). No script text, date, note or reason is ever put in them.
return [
    'brief_sent' => [
        'subject' => 'Vaš brief je pripravljen: :campaign',
        'body' => 'Vaš brief za :campaign je pripravljen. Odprite ga in nam sporočite, da ste ga videli.',
    ],
    'ack_overdue' => [
        'subject' => 'Prosimo, potrdite svoj brief: :campaign',
        'body' => 'Rok za potrditev briefa za :campaign je potekel. Odprite ga in ga potrdite ali obvestite agencijo, če ne morete sodelovati.',
    ],
    'cta' => 'Odpri brief',
];
