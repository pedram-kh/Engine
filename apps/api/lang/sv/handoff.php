<?php

declare(strict_types=1);

// PL-6.2: the two mails of the hand-off ("brief received", "overdue"). No script text, date, note or reason is ever put in them.
return [
    'brief_sent' => [
        'subject' => 'Din brief är klar: :campaign',
        'body' => 'Din brief för :campaign är klar. Öppna den och låt oss veta att du har sett den.',
    ],
    'ack_overdue' => [
        'subject' => 'Bekräfta din brief: :campaign',
        'body' => 'Datumet för att bekräfta din brief för :campaign har passerat. Öppna den och bekräfta den, eller meddela byrån om du inte kan delta.',
    ],
    'cta' => 'Öppna briefen',
];
