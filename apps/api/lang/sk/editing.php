<?php

declare(strict_types=1);

// PL-7.1: the first mail of video editing ("a job was assigned to you"). No brand, creator or script name, no note, no date.
// Machine-written translation (PL-7.1), not reviewed by a native speaker.
return [
    'greeting' => 'Dobrý deň, :name,',
    'job_assigned' => [
        'subject' => 'Nová úloha strihu pre vás',
        'body' => 'Bola vám pridelená úloha strihu. Otvorte ju a uvidíte scenár, schválené zábery a zadanie.',
    ],
    'cta' => 'Otvoriť úlohu',
    // Machine-written translation (PL-7.3), not reviewed by a native speaker.
    // PL-7.3: the mail to the editor when a reviewer asks for changes (once per round). No brand, creator, comment or note text.
    'changes_requested' => [
        'subject' => 'Vo vašej úlohe strihu boli vyžiadané zmeny',
        'body' => 'Agentúra si pozrela váš strih a vyžiadala zmeny. Otvorte opravy, aby ste videli, čo upraviť, potom nahrajte nové verzie a odošlite znova.',
        'cta' => 'Otvoriť opravy',
    ],
];
