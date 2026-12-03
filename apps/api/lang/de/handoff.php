<?php

declare(strict_types=1);

// PL-6.2: the two mails of the hand-off ("brief received", "overdue"). No script text, date, note or reason is ever put in them.
return [
    'brief_sent' => [
        'subject' => 'Dein Briefing ist bereit: :campaign',
        'body' => 'Dein Briefing für :campaign ist bereit. Bitte öffne es und gib uns Bescheid, dass du es gesehen hast.',
    ],
    'ack_overdue' => [
        'subject' => 'Bitte bestätige dein Briefing: :campaign',
        'body' => 'Das Datum, bis zu dem du dein Briefing für :campaign bestätigen solltest, ist verstrichen. Bitte öffne es und bestätige es, oder sag der Agentur Bescheid, falls du nicht teilnehmen kannst.',
    ],
    'cta' => 'Briefing öffnen',
];
