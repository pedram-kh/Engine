<?php

declare(strict_types=1);

// PL-7.1: the first mail of video editing ("a job was assigned to you"). No brand, creator or script name, no note, no date.
// Machine-written translation (PL-7.1), not reviewed by a native speaker.
return [
    'greeting' => 'Dobrý den, :name,',
    'job_assigned' => [
        'subject' => 'Nová úloha střihu pro vás',
        'body' => 'Byla vám přidělena úloha střihu. Otevřete ji a uvidíte scénář, schválené záběry a zadání.',
    ],
    'cta' => 'Otevřít úlohu',
    // Machine-written translation (PL-7.3), not reviewed by a native speaker.
    // PL-7.3: the mail to the editor when a reviewer asks for changes (once per round). No brand, creator, comment or note text.
    'changes_requested' => [
        'subject' => 'U vaší úlohy střihu byly vyžádány změny',
        'body' => 'Agentura si prohlédla váš střih a vyžádala změny. Otevřete opravy, abyste viděli, co upravit, pak nahrajte nové verze a odešlete znovu.',
        'cta' => 'Otevřít opravy',
    ],
];
