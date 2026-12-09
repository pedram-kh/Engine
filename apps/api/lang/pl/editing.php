<?php

declare(strict_types=1);

// PL-7.1: the first mail of video editing ("a job was assigned to you"). No brand, creator or script name, no note, no date.
// Machine-written translation (PL-7.1), not reviewed by a native speaker.
return [
    'greeting' => 'Cześć :name,',
    'job_assigned' => [
        'subject' => 'Nowe zlecenie montażu dla Ciebie',
        'body' => 'Przydzielono Ci zlecenie montażu. Otwórz je, aby zobaczyć scenariusz, zatwierdzony materiał i wymagania.',
    ],
    'cta' => 'Otwórz zlecenie',
    // Machine-written translation (PL-7.3), not reviewed by a native speaker.
    // PL-7.3: the mail to the editor when a reviewer asks for changes (once per round). No brand, creator, comment or note text.
    'changes_requested' => [
        'subject' => 'Poproszono o zmiany w Twoim zleceniu montażu',
        'body' => 'Agencja obejrzała Twój montaż i poprosiła o zmiany. Otwórz poprawki, aby zobaczyć, co poprawić, a następnie prześlij nowe wersje i wyślij ponownie.',
        'cta' => 'Otwórz poprawki',
    ],
];
