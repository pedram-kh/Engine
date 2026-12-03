<?php

declare(strict_types=1);

// PL-6.2: the two mails of the hand-off ("brief received", "overdue"). No script text, date, note or reason is ever put in them.
return [
    'brief_sent' => [
        'subject' => 'Dit brief er klar: :campaign',
        'body' => 'Dit brief til :campaign er klar. Åbn det, og lad os vide, at du har set det.',
    ],
    'ack_overdue' => [
        'subject' => 'Bekræft dit brief: :campaign',
        'body' => 'Datoen for at bekræfte dit brief til :campaign er overskredet. Åbn det og bekræft det, eller giv bureauet besked, hvis du ikke kan deltage.',
    ],
    'cta' => 'Åbn briefet',
];
