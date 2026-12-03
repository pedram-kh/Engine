<?php

declare(strict_types=1);

// PL-6.2: the two mails of the hand-off ("brief received", "overdue"). No script text, date, note or reason is ever put in them.
return [
    'brief_sent' => [
        'subject' => 'Tá do bhriefing réidh: :campaign',
        'body' => 'Tá do bhriefing do :campaign réidh. Oscail é agus lig dúinn a fhios go bhfuil sé feicthe agat.',
    ],
    'ack_overdue' => [
        'subject' => 'Deimhnigh do bhriefing le do thoil: :campaign',
        'body' => 'Tá an dáta chun do bhriefing do :campaign a dheimhniú imithe. Oscail é agus deimhnigh é, nó inis don ghníomhaireacht mura féidir leat páirt a ghlacadh.',
    ],
    'cta' => 'Oscail an briefing',
];
