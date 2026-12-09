<?php

declare(strict_types=1);

// PL-7.1: the first mail of video editing ("a job was assigned to you"). No brand, creator or script name, no note, no date.
// Machine-written translation (PL-7.1), not reviewed by a native speaker.
return [
    'greeting' => 'Sveiki, :name!',
    'job_assigned' => [
        'subject' => 'Jauns montāžas darbs jums',
        'body' => 'Jums ir piešķirts montāžas darbs. Atveriet to, lai redzētu scenāriju, apstiprināto materiālu un prasības.',
    ],
    'cta' => 'Atvērt darbu',
    // Machine-written translation (PL-7.3), not reviewed by a native speaker.
    // PL-7.3: the mail to the editor when a reviewer asks for changes (once per round). No brand, creator, comment or note text.
    'changes_requested' => [
        'subject' => 'Jūsu montāžas darbā lūgtas izmaiņas',
        'body' => 'Aģentūra noskatījās jūsu montāžu un lūdza izmaiņas. Atveriet labojumus, lai redzētu, kas jālabo, pēc tam augšupielādējiet jaunas versijas un iesniedziet atkārtoti.',
        'cta' => 'Atvērt labojumus',
    ],
];
