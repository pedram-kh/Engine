<?php

declare(strict_types=1);

// PL-6.2: the two mails of the hand-off ("brief received", "overdue"). No script text, date, note or reason is ever put in them.
return [
    'brief_sent' => [
        'subject' => 'Váš brief je pripravený: :campaign',
        'body' => 'Váš brief ku kampani :campaign je pripravený. Otvorte ho a dajte nám vedieť, že ste ho videli.',
    ],
    'ack_overdue' => [
        'subject' => 'Potvrďte, prosím, svoj brief: :campaign',
        'body' => 'Termín na potvrdenie briefu ku kampani :campaign už uplynul. Otvorte ho a potvrďte ho, alebo dajte agentúre vedieť, že sa nemôžete zúčastniť.',
    ],
    'cta' => 'Otvoriť brief',
];
