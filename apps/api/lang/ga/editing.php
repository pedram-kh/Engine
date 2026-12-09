<?php

declare(strict_types=1);

// PL-7.1: the first mail of video editing ("a job was assigned to you"). No brand, creator or script name, no note, no date.
// Machine-written translation (PL-7.1), not reviewed by a native speaker.
return [
    'greeting' => 'Dia duit :name,',
    'job_assigned' => [
        'subject' => 'Jab eagarthóireachta nua duit',
        'body' => 'Sannadh jab eagarthóireachta duit. Oscail é chun an script, an píosaí scannáin ceadaithe agus an tsonraíocht a fheiceáil.',
    ],
    'cta' => 'Oscail an jab',
    // Machine-written translation (PL-7.3), not reviewed by a native speaker.
    // PL-7.3: the mail to the editor when a reviewer asks for changes (once per round). No brand, creator, comment or note text.
    'changes_requested' => [
        'subject' => 'Iarradh athruithe ar do jab eagarthóireachta',
        'body' => 'Bhreathnaigh an ghníomhaireacht ar d’eagarthóireacht agus d’iarr sí athruithe. Oscail na hathbhreithnithe chun a fheiceáil cad atá le ceartú, ansin uaslódáil leaganacha nua agus seol arís.',
        'cta' => 'Oscail na hathbhreithnithe',
    ],
];
