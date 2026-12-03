<?php

declare(strict_types=1);

// PL-6.2: the two mails of the hand-off ("brief received", "overdue"). No script text, date, note or reason is ever put in them.
return [
    'brief_sent' => [
        'subject' => 'Your brief is ready: :campaign',
        'body' => 'Your brief for :campaign is ready. Please open it and let us know you have seen it.',
    ],
    'ack_overdue' => [
        'subject' => 'Please acknowledge your brief: :campaign',
        'body' => 'The date to acknowledge your brief for :campaign has passed. Please open it and acknowledge it, or tell the agency if you cannot take part.',
    ],
    'cta' => 'Open the brief',
];
