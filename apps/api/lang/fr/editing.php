<?php

declare(strict_types=1);

// PL-7.1: the first mail of video editing ("a job was assigned to you"). No brand, creator or script name, no note, no date.
// Machine-written translation (PL-7.1), not reviewed by a native speaker.
return [
    'greeting' => 'Bonjour :name,',
    'job_assigned' => [
        'subject' => 'Un nouveau travail de montage pour vous',
        'body' => 'Un travail de montage vous a été attribué. Ouvrez-le pour voir le script, les images approuvées et le cahier des charges.',
    ],
    'cta' => 'Ouvrir le travail',
    // Machine-written translation (PL-7.3), not reviewed by a native speaker.
    // PL-7.3: the mail to the editor when a reviewer asks for changes (once per round). No brand, creator, comment or note text.
    'changes_requested' => [
        'subject' => 'Des modifications ont été demandées sur votre travail de montage',
        'body' => 'L’agence a regardé votre montage et a demandé des modifications. Ouvrez les révisions pour voir quoi corriger, puis téléversez de nouvelles versions et renvoyez.',
        'cta' => 'Ouvrir les révisions',
    ],
];
