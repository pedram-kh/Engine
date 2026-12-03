<?php

declare(strict_types=1);

// PL-6.2: the two mails of the hand-off ("brief received", "overdue"). No script text, date, note or reason is ever put in them.
return [
    'brief_sent' => [
        'subject' => 'Jūsų brifas paruoštas: :campaign',
        'body' => 'Jūsų brifas kampanijai :campaign paruoštas. Atidarykite jį ir praneškite, kad jį matėte.',
    ],
    'ack_overdue' => [
        'subject' => 'Prašome patvirtinti brifą: :campaign',
        'body' => 'Kampanijos :campaign brifo patvirtinimo terminas praėjo. Atidarykite jį ir patvirtinkite arba praneškite agentūrai, jei negalite dalyvauti.',
    ],
    'cta' => 'Atidaryti brifą',
];
