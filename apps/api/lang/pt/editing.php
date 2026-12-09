<?php

declare(strict_types=1);

// PL-7.1: the first mail of video editing ("a job was assigned to you"). No brand, creator or script name, no note, no date.
// Machine-written translation (PL-7.1), not reviewed by a native speaker.
return [
    'greeting' => 'Olá :name,',
    'job_assigned' => [
        'subject' => 'Um novo trabalho de edição para si',
        'body' => 'Foi-lhe atribuído um trabalho de edição. Abra-o para ver o guião, as gravações aprovadas e as especificações.',
    ],
    'cta' => 'Abrir o trabalho',
    // Machine-written translation (PL-7.3), not reviewed by a native speaker.
    // PL-7.3: the mail to the editor when a reviewer asks for changes (once per round). No brand, creator, comment or note text.
    'changes_requested' => [
        'subject' => 'Foram pedidas alterações ao seu trabalho de edição',
        'body' => 'A agência viu a sua edição e pediu alterações. Abra as revisões para ver o que corrigir, depois carregue novas versões e volte a enviar.',
        'cta' => 'Abrir as revisões',
    ],
];
