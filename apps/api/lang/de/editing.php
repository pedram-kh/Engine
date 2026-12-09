<?php

declare(strict_types=1);

// PL-7.1: the first mail of video editing ("a job was assigned to you"). No brand, creator or script name, no note, no date.
// Machine-written translation (PL-7.1), not reviewed by a native speaker.
return [
    'greeting' => 'Hallo :name,',
    'job_assigned' => [
        'subject' => 'Ein neuer Schnittauftrag für dich',
        'body' => 'Dir wurde ein Schnittauftrag zugewiesen. Öffne ihn, um das Skript, das freigegebene Material und die Vorgaben zu sehen.',
    ],
    'cta' => 'Auftrag öffnen',
    // Machine-written translation (PL-7.3), not reviewed by a native speaker.
    // PL-7.3: the mail to the editor when a reviewer asks for changes (once per round). No brand, creator, comment or note text.
    'changes_requested' => [
        'subject' => 'Für deinen Schnittauftrag wurden Änderungen angefordert',
        'body' => 'Die Agentur hat sich deinen Schnitt angesehen und Änderungen angefordert. Öffne die Korrekturen, um zu sehen, was zu ändern ist, lade dann neue Versionen hoch und reiche erneut ein.',
        'cta' => 'Korrekturen öffnen',
    ],
];
