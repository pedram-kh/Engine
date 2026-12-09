<?php

declare(strict_types=1);

// PL-7.1: the first mail of video editing ("a job was assigned to you"). No brand, creator or script name, no note, no date.
// Machine-written translation (PL-7.1), not reviewed by a native speaker.
return [
    'greeting' => 'Pozdrav, :name,',
    'job_assigned' => [
        'subject' => 'Novi posao montaže za vas',
        'body' => 'Dodijeljen vam je posao montaže. Otvorite ga da vidite scenarij, odobrene snimke i specifikaciju.',
    ],
    'cta' => 'Otvori posao',
    // Machine-written translation (PL-7.3), not reviewed by a native speaker.
    // PL-7.3: the mail to the editor when a reviewer asks for changes (once per round). No brand, creator, comment or note text.
    'changes_requested' => [
        'subject' => 'Zatražene su izmjene vašeg posla montaže',
        'body' => 'Agencija je pogledala vašu montažu i zatražila izmjene. Otvorite ispravke da vidite što popraviti, zatim učitajte nove verzije i ponovno pošaljite.',
        'cta' => 'Otvori ispravke',
    ],
];
