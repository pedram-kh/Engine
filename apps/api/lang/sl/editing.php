<?php

declare(strict_types=1);

// PL-7.1: the first mail of video editing ("a job was assigned to you"). No brand, creator or script name, no note, no date.
// Machine-written translation (PL-7.1), not reviewed by a native speaker.
return [
    'greeting' => 'Pozdravljeni, :name,',
    'job_assigned' => [
        'subject' => 'Novo delo montaže za vas',
        'body' => 'Dodeljeno vam je delo montaže. Odprite ga, da vidite scenarij, odobrene posnetke in specifikacijo.',
    ],
    'cta' => 'Odpri delo',
    // Machine-written translation (PL-7.3), not reviewed by a native speaker.
    // PL-7.3: the mail to the editor when a reviewer asks for changes (once per round). No brand, creator, comment or note text.
    'changes_requested' => [
        'subject' => 'Pri vašem delu montaže so bile zahtevane spremembe',
        'body' => 'Agencija si je ogledala vašo montažo in zahtevala spremembe. Odprite popravke, da vidite, kaj popraviti, nato naložite nove različice in ponovno oddajte.',
        'cta' => 'Odpri popravke',
    ],
];
