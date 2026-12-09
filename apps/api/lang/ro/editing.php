<?php

declare(strict_types=1);

// PL-7.1: the first mail of video editing ("a job was assigned to you"). No brand, creator or script name, no note, no date.
// Machine-written translation (PL-7.1), not reviewed by a native speaker.
return [
    'greeting' => 'Bună, :name,',
    'job_assigned' => [
        'subject' => 'O nouă lucrare de montaj pentru tine',
        'body' => 'Ți-a fost atribuită o lucrare de montaj. Deschide-o pentru a vedea scenariul, materialul aprobat și specificațiile.',
    ],
    'cta' => 'Deschide lucrarea',
    // Machine-written translation (PL-7.3), not reviewed by a native speaker.
    // PL-7.3: the mail to the editor when a reviewer asks for changes (once per round). No brand, creator, comment or note text.
    'changes_requested' => [
        'subject' => 'S-au cerut modificări la lucrarea ta de montaj',
        'body' => 'Agenția ți-a văzut montajul și a cerut modificări. Deschide reviziile pentru a vedea ce trebuie corectat, apoi încarcă versiuni noi și trimite din nou.',
        'cta' => 'Deschide reviziile',
    ],
];
