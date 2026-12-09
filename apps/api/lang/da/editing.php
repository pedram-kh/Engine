<?php

declare(strict_types=1);

// PL-7.1: the first mail of video editing ("a job was assigned to you"). No brand, creator or script name, no note, no date.
// Machine-written translation (PL-7.1), not reviewed by a native speaker.
return [
    'greeting' => 'Hej :name,',
    'job_assigned' => [
        'subject' => 'En ny redigeringsopgave til dig',
        'body' => 'Du har fået tildelt en redigeringsopgave. Åbn den for at se manuskriptet, de godkendte optagelser og specifikationen.',
    ],
    'cta' => 'Åbn opgaven',
    // Machine-written translation (PL-7.3), not reviewed by a native speaker.
    // PL-7.3: the mail to the editor when a reviewer asks for changes (once per round). No brand, creator, comment or note text.
    'changes_requested' => [
        'subject' => 'Der er bedt om ændringer i din redigeringsopgave',
        'body' => 'Bureauet har set dine klip og bedt om ændringer. Åbn rettelserne for at se, hvad der skal rettes, og upload derefter nye versioner og send igen.',
        'cta' => 'Åbn rettelserne',
    ],
];
