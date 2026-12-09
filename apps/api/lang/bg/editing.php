<?php

declare(strict_types=1);

// PL-7.1: the first mail of video editing ("a job was assigned to you"). No brand, creator or script name, no note, no date.
// Machine-written translation (PL-7.1), not reviewed by a native speaker.
return [
    'greeting' => 'Здравейте, :name,',
    'job_assigned' => [
        'subject' => 'Нова задача за монтаж за вас',
        'body' => 'Възложена ви е задача за монтаж. Отворете я, за да видите сценария, одобрените кадри и изискванията.',
    ],
    'cta' => 'Отворете задачата',
    // Machine-written translation (PL-7.3), not reviewed by a native speaker.
    // PL-7.3: the mail to the editor when a reviewer asks for changes (once per round). No brand, creator, comment or note text.
    'changes_requested' => [
        'subject' => 'Поискани са промени по вашата задача за монтаж',
        'body' => 'Агенцията прегледа монтажа ви и поиска промени. Отворете корекциите, за да видите какво да поправите, след това качете нови версии и изпратете отново.',
        'cta' => 'Отворете корекциите',
    ],
];
