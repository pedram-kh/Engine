<?php

declare(strict_types=1);

return [
    'system' => [
        'assignment' => [
            'contracted' => 'Contractul a fost semnat — producția poate începe.',
            'contracted_without_contract' => 'Producția poate începe.',
            'contracted_as_candidate' => 'Acceptat ca candidat, sub rezerva aprobării mărcii.',
            'draft_submitted' => 'Ciorna a fost trimisă pentru revizuire.',
            'draft_approved' => 'Ciorna a fost aprobată.',
            'revision_requested' => 'Au fost solicitate revizuiri ale ciornei.',
            'draft_rejected' => 'Ciorna a fost respinsă.',
            'posted_by_creator' => 'Creatorul a marcat conținutul ca publicat.',
            'live_verified' => 'Postarea live a fost verificată.',
            'manually_verified' => 'Postarea a fost verificată manual.',
            'resubmit_requested' => 'A fost solicitată retrimiterea.',
            'payment_released' => 'Plata a fost eliberată.',
        ],
    ],
    'digest' => [
        'subject' => 'Aveți mesaje necitite',
        'greeting' => 'Bună ziua, :name,',
        'intro' => 'Aveți :count mesaj/e necitit/e în :threads conversații.',
        'cta' => 'Deschideți mesajele',
        'thread_line' => ':campaign cu :counterparty — :count necitit/e',
        'unknown_campaign' => 'campanie',
        'unknown_counterparty' => 'cineva',
    ],

    'new_message' => [
        'subject_campaign' => 'Mesaj nou despre :counterparty',
        'subject_relationship' => 'Mesaj nou de la :counterparty',
        'greeting' => 'Bună ziua, :name,',
        'body_campaign' => ':sender v-a trimis un mesaj nou despre ":counterparty".',
        'body_relationship' => ':sender de la :counterparty v-a trimis un mesaj nou.',
        'cta' => 'Deschideți conversația',
    ],
];
