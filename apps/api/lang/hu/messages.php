<?php

declare(strict_types=1);

return [
    'system' => [
        'assignment' => [
            'contracted' => 'A szerződés aláírva — a gyártás megkezdődhet.',
            'contracted_without_contract' => 'A gyártás megkezdődhet.',
            'contracted_as_candidate' => 'Jelöltként elfogadva, a márka jóváhagyásától függően.',
            'draft_submitted' => 'A vázlat ellenőrzésre beküldve.',
            'draft_approved' => 'A vázlat jóváhagyva.',
            'revision_requested' => 'Vázlat módosításait kérték.',
            'draft_rejected' => 'A vázlat elutasítva.',
            'posted_by_creator' => 'Az alkotó közzétettként jelölte a tartalmat.',
            'live_verified' => 'Az élő bejegyzés ellenőrizve.',
            'manually_verified' => 'A bejegyzés manuálisan ellenőrizve.',
            'resubmit_requested' => 'Újbóli beküldést kértek.',
            'payment_released' => 'A fizetés kiadva.',
        ],
    ],
    'digest' => [
        'subject' => 'Olvasatlan üzenetei vannak',
        'greeting' => 'Kedves :name,',
        'intro' => ':count olvasatlan üzenete van :threads beszélgetésben.',
        'cta' => 'Üzenetek megnyitása',
        'thread_line' => ':campaign :counterparty-val — :count olvasatlan',
        'unknown_campaign' => 'kampány',
        'unknown_counterparty' => 'valaki',
    ],

    'new_message' => [
        'subject_campaign' => 'Új üzenet erről: :counterparty',
        'subject_relationship' => 'Új üzenet tőle: :counterparty',
        'greeting' => 'Kedves :name,',
        'body_campaign' => ':sender új üzenetet küldött erről: ":counterparty".',
        'body_relationship' => ':sender (:counterparty) új üzenetet küldött.',
        'cta' => 'Beszélgetés megnyitása',
    ],
];
