<?php

declare(strict_types=1);

// PL-7.1: the first mail of video editing ("a job was assigned to you"). No brand, creator or script name, no note, no date.
// Machine-written translation (PL-7.1), not reviewed by a native speaker.
return [
    'greeting' => 'Tere, :name!',
    'job_assigned' => [
        'subject' => 'Uus montaažitöö sulle',
        'body' => 'Sulle on määratud montaažitöö. Ava see, et näha stsenaariumi, kinnitatud materjali ja nõudeid.',
    ],
    'cta' => 'Ava töö',
    // Machine-written translation (PL-7.3), not reviewed by a native speaker.
    // PL-7.3: the mail to the editor when a reviewer asks for changes (once per round). No brand, creator, comment or note text.
    'changes_requested' => [
        'subject' => 'Sinu montaažitöös paluti muudatusi',
        'body' => 'Agentuur vaatas sinu montaaži üle ja palus muudatusi. Ava parandused, et näha, mida parandada, seejärel laadi üles uued versioonid ja saada uuesti.',
        'cta' => 'Ava parandused',
    ],
];
