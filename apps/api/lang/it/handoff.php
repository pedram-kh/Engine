<?php

declare(strict_types=1);

// PL-6.2: the two mails of the hand-off ("brief received", "overdue"). No script text, date, note or reason is ever put in them.
return [
    'brief_sent' => [
        'subject' => 'Il tuo brief è pronto: :campaign',
        'body' => 'Il tuo brief per :campaign è pronto. Aprilo e facci sapere che lo hai visto.',
    ],
    'ack_overdue' => [
        'subject' => 'Conferma il tuo brief: :campaign',
        'body' => 'La data per confermare il tuo brief per :campaign è passata. Aprilo e confermalo, oppure avvisa l\'agenzia se non puoi partecipare.',
    ],
    'cta' => 'Apri il brief',
];
