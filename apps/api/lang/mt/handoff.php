<?php

declare(strict_types=1);

// PL-6.2: the two mails of the hand-off ("brief received", "overdue"). No script text, date, note or reason is ever put in them.
return [
    'brief_sent' => [
        'subject' => 'Il-brief tiegħek lest: :campaign',
        'body' => 'Il-brief tiegħek għal :campaign huwa lest. Iftaħha u ħallina nkunu nafu li rajtha.',
    ],
    'ack_overdue' => [
        'subject' => 'Jekk jogħġbok ikkonferma l-brief tiegħek: :campaign',
        'body' => 'Id-data biex tikkonferma l-brief tiegħek għal :campaign għaddiet. Iftaħha u kkonfermaha, jew għid lill-aġenzija jekk ma tistax tipparteċipa.',
    ],
    'cta' => 'Iftaħ il-brief',
];
