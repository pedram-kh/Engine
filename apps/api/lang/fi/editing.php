<?php

declare(strict_types=1);

// PL-7.1: the first mail of video editing ("a job was assigned to you"). No brand, creator or script name, no note, no date.
// Machine-written translation (PL-7.1), not reviewed by a native speaker.
return [
    'greeting' => 'Hei :name,',
    'job_assigned' => [
        'subject' => 'Uusi editointityö sinulle',
        'body' => 'Sinulle on annettu editointityö. Avaa se nähdäksesi käsikirjoituksen, hyväksytyn kuvamateriaalin ja vaatimukset.',
    ],
    'cta' => 'Avaa työ',
    // Machine-written translation (PL-7.3), not reviewed by a native speaker.
    // PL-7.3: the mail to the editor when a reviewer asks for changes (once per round). No brand, creator, comment or note text.
    'changes_requested' => [
        'subject' => 'Editointityöhösi pyydettiin muutoksia',
        'body' => 'Toimisto katsoi editointisi ja pyysi muutoksia. Avaa korjaukset nähdäksesi, mitä pitää korjata, lataa sitten uudet versiot ja lähetä uudelleen.',
        'cta' => 'Avaa korjaukset',
    ],
];
