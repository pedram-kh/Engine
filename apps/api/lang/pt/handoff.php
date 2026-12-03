<?php

declare(strict_types=1);

// PL-6.2: the two mails of the hand-off ("brief received", "overdue"). No script text, date, note or reason is ever put in them.
return [
    'brief_sent' => [
        'subject' => 'O teu briefing está pronto: :campaign',
        'body' => 'O teu briefing para :campaign está pronto. Abre-o e diz-nos que o viste.',
    ],
    'ack_overdue' => [
        'subject' => 'Por favor, confirma o teu briefing: :campaign',
        'body' => 'A data para confirmares o teu briefing de :campaign já passou. Abre-o e confirma, ou avisa a agência se não puderes participar.',
    ],
    'cta' => 'Abrir o briefing',
];
