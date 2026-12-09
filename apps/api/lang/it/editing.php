<?php

declare(strict_types=1);

// PL-7.1: the first mail of video editing ("a job was assigned to you"). No brand, creator or script name, no note, no date.
// Machine-written translation (PL-7.1), not reviewed by a native speaker.
return [
    'greeting' => 'Ciao :name,',
    'job_assigned' => [
        'subject' => 'Un nuovo lavoro di montaggio per te',
        'body' => 'Ti è stato assegnato un lavoro di montaggio. Aprilo per vedere lo script, il girato approvato e le specifiche.',
    ],
    'cta' => 'Apri il lavoro',
    // Machine-written translation (PL-7.3), not reviewed by a native speaker.
    // PL-7.3: the mail to the editor when a reviewer asks for changes (once per round). No brand, creator, comment or note text.
    'changes_requested' => [
        'subject' => 'Sono state richieste modifiche al tuo lavoro di montaggio',
        'body' => 'L’agenzia ha visto il tuo montaggio e ha richiesto modifiche. Apri le revisioni per vedere cosa correggere, poi carica le nuove versioni e invia di nuovo.',
        'cta' => 'Apri le revisioni',
    ],
];
