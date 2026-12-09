<?php

declare(strict_types=1);

// PL-7.1: the first mail of video editing ("a job was assigned to you"). No brand, creator or script name, no note, no date.
// Machine-written translation (PL-7.1), not reviewed by a native speaker.
return [
    'greeting' => 'Hallo :name,',
    'job_assigned' => [
        'subject' => 'Een nieuwe montageopdracht voor je',
        'body' => 'Er is een montageopdracht aan je toegewezen. Open hem om het script, de goedgekeurde beelden en de specificaties te zien.',
    ],
    'cta' => 'Opdracht openen',
    // Machine-written translation (PL-7.3), not reviewed by a native speaker.
    // PL-7.3: the mail to the editor when a reviewer asks for changes (once per round). No brand, creator, comment or note text.
    'changes_requested' => [
        'subject' => 'Er zijn wijzigingen gevraagd voor je montageopdracht',
        'body' => 'Het bureau heeft je montage bekeken en wijzigingen gevraagd. Open de revisies om te zien wat je moet aanpassen, upload daarna nieuwe versies en dien opnieuw in.',
        'cta' => 'Open de revisies',
    ],
];
