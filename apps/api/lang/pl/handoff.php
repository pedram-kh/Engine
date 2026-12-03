<?php

declare(strict_types=1);

// PL-6.2: the two mails of the hand-off ("brief received", "overdue"). No script text, date, note or reason is ever put in them.
return [
    'brief_sent' => [
        'subject' => 'Twój brief jest gotowy: :campaign',
        'body' => 'Twój brief do kampanii :campaign jest gotowy. Otwórz go i daj nam znać, że go widziałeś.',
    ],
    'ack_overdue' => [
        'subject' => 'Potwierdź swój brief: :campaign',
        'body' => 'Termin potwierdzenia briefu do kampanii :campaign minął. Otwórz go i potwierdź albo poinformuj agencję, jeśli nie możesz wziąć udziału.',
    ],
    'cta' => 'Otwórz brief',
];
