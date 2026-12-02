<?php

declare(strict_types=1);

return [
    'system' => [
        'assignment' => [
            'contracted' => 'Договорът е подписан — производството може да започне.',
            'contracted_without_contract' => 'Производството може да започне.',
            'contracted_as_candidate' => 'Приет като кандидат, при условие че марката одобри.',
            'draft_submitted' => 'Черновата е изпратена за преглед.',
            'draft_approved' => 'Черновата е одобрена.',
            'revision_requested' => 'Поискани са ревизии на черновата.',
            'draft_rejected' => 'Черновата е отхвърлена.',
            'posted_by_creator' => 'Творецът е отбелязал съдържанието като публикувано.',
            'live_verified' => 'Живата публикация е верифицирана.',
            'manually_verified' => 'Публикацията е верифицирана ръчно.',
            'resubmit_requested' => 'Поискано е повторно изпращане.',
            'payment_released' => 'Плащането е освободено.',
        ],
    ],

    'digest' => [
        'subject' => 'Имате непрочетени съобщения',
        'greeting' => 'Здравей, :name,',
        'intro' => 'Имате :count непрочетено/и съобщение/я в :threads разговора/и.',
        'cta' => 'Отвори съобщенията',
        'thread_line' => ':campaign с :counterparty — :count непрочетено/и',
        'unknown_campaign' => 'кампания',
        'unknown_counterparty' => 'някой',
    ],

    'new_message' => [
        'subject_campaign' => 'Ново съобщение относно :counterparty',
        'subject_relationship' => 'Ново съобщение от :counterparty',
        'greeting' => 'Здравей, :name,',
        'body_campaign' => ':sender ви изпрати ново съобщение относно ":counterparty".',
        'body_relationship' => ':sender от :counterparty ви изпрати ново съобщение.',
        'cta' => 'Отвори разговора',
    ],

    // PL-6.1 (P2): the agency may not write to a creator who has not been told yet.
    'creator_not_revealed' => 'На този създател още не е казано. Той ще чуе от вас, когато брифът бъде изпратен или когато му съобщите, че не е избран.',
];
