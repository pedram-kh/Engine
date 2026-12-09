<?php

declare(strict_types=1);

// PL-7.1: the first mail of video editing ("a job was assigned to you"). No brand, creator or script name, no note, no date.
// Machine-written translation (PL-7.1), not reviewed by a native speaker.
return [
    'greeting' => 'Sveiki, :name,',
    'job_assigned' => [
        'subject' => 'Naujas montavimo darbas jums',
        'body' => 'Jums priskirtas montavimo darbas. Atidarykite jį, kad pamatytumėte scenarijų, patvirtintą medžiagą ir reikalavimus.',
    ],
    'cta' => 'Atidaryti darbą',
    // Machine-written translation (PL-7.3), not reviewed by a native speaker.
    // PL-7.3: the mail to the editor when a reviewer asks for changes (once per round). No brand, creator, comment or note text.
    'changes_requested' => [
        'subject' => 'Jūsų montavimo darbe paprašyta pakeitimų',
        'body' => 'Agentūra peržiūrėjo jūsų montažą ir paprašė pakeitimų. Atidarykite pataisas, kad pamatytumėte, ką pataisyti, tada įkelkite naujas versijas ir pateikite iš naujo.',
        'cta' => 'Atidaryti pataisas',
    ],
];
