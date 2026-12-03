<?php

declare(strict_types=1);

// PL-6.2: the two mails of the hand-off ("brief received", "overdue"). No script text, date, note or reason is ever put in them.
return [
    'brief_sent' => [
        'subject' => 'Votre brief est prêt : :campaign',
        'body' => 'Votre brief pour :campaign est prêt. Merci de l\'ouvrir et de nous confirmer que vous l\'avez vu.',
    ],
    'ack_overdue' => [
        'subject' => 'Merci de confirmer la réception de votre brief : :campaign',
        'body' => 'La date pour confirmer la réception de votre brief pour :campaign est dépassée. Merci de l\'ouvrir et de le confirmer, ou de prévenir l\'agence si vous ne pouvez pas participer.',
    ],
    'cta' => 'Ouvrir le brief',
];
