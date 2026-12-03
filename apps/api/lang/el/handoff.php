<?php

declare(strict_types=1);

// PL-6.2: the two mails of the hand-off ("brief received", "overdue"). No script text, date, note or reason is ever put in them.
return [
    'brief_sent' => [
        'subject' => 'Το briefing σας είναι έτοιμο: :campaign',
        'body' => 'Το briefing σας για την καμπάνια :campaign είναι έτοιμο. Ανοίξτε το και ενημερώστε μας ότι το είδατε.',
    ],
    'ack_overdue' => [
        'subject' => 'Παρακαλούμε επιβεβαιώστε το briefing: :campaign',
        'body' => 'Η ημερομηνία επιβεβαίωσης του briefing για την καμπάνια :campaign έχει περάσει. Ανοίξτε το και επιβεβαιώστε το ή ενημερώστε το πρακτορείο αν δεν μπορείτε να συμμετάσχετε.',
    ],
    'cta' => 'Άνοιγμα του briefing',
];
