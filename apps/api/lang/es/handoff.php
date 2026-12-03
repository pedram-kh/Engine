<?php

declare(strict_types=1);

// PL-6.2: the two mails of the hand-off ("brief received", "overdue"). No script text, date, note or reason is ever put in them.
return [
    'brief_sent' => [
        'subject' => 'Tu briefing está listo: :campaign',
        'body' => 'Tu briefing para :campaign está listo. Ábrelo y avísanos de que lo has visto.',
    ],
    'ack_overdue' => [
        'subject' => 'Por favor, confirma tu briefing: :campaign',
        'body' => 'La fecha para confirmar tu briefing de :campaign ya ha pasado. Ábrelo y confírmalo, o avisa a la agencia si no puedes participar.',
    ],
    'cta' => 'Abrir el briefing',
];
