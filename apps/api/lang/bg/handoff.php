<?php

declare(strict_types=1);

// PL-6.2: the two mails of the hand-off ("brief received", "overdue"). No script text, date, note or reason is ever put in them.
return [
    'brief_sent' => [
        'subject' => 'Вашият бриф е готов: :campaign',
        'body' => 'Вашият бриф за :campaign е готов. Отворете го и ни уведомете, че сте го видели.',
    ],
    'ack_overdue' => [
        'subject' => 'Моля, потвърдете брифа си: :campaign',
        'body' => 'Срокът за потвърждаване на брифа за :campaign е изтекъл. Отворете го и го потвърдете или уведомете агенцията, ако не можете да участвате.',
    ],
    'cta' => 'Отвори брифа',
];
