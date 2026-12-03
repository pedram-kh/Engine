<?php

declare(strict_types=1);

// PL-6.2: the two mails of the hand-off ("brief received", "overdue"). No script text, date, note or reason is ever put in them.
return [
    'brief_sent' => [
        'subject' => 'Váš brief je připraven: :campaign',
        'body' => 'Váš brief ke kampani :campaign je připraven. Otevřete ho a dejte nám vědět, že jste ho viděli.',
    ],
    'ack_overdue' => [
        'subject' => 'Potvrďte prosím svůj brief: :campaign',
        'body' => 'Termín pro potvrzení briefu ke kampani :campaign už uplynul. Otevřete ho a potvrďte ho, nebo dejte agentuře vědět, že se nemůžete zúčastnit.',
    ],
    'cta' => 'Otevřít brief',
];
