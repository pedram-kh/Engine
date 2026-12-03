<?php

declare(strict_types=1);

// PL-6.2: the two mails of the hand-off ("brief received", "overdue"). No script text, date, note or reason is ever put in them.
return [
    'brief_sent' => [
        'subject' => 'Sinu briif on valmis: :campaign',
        'body' => 'Sinu briif kampaaniale :campaign on valmis. Ava see ja anna meile teada, et oled seda näinud.',
    ],
    'ack_overdue' => [
        'subject' => 'Palun kinnita oma briif: :campaign',
        'body' => 'Kampaania :campaign briifi kinnitamise tähtaeg on möödas. Ava see ja kinnita või anna agentuurile teada, kui sa ei saa osaleda.',
    ],
    'cta' => 'Ava briif',
];
