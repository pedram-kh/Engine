<?php

declare(strict_types=1);

// AH-102 — mobile push copy for the creator app (14 eligible notification types).
//
// Keyed by the notification type's dotted value with `.` → `_`. Each type has a
// fixed `title` and an optional `body`. Privacy contract (Q6): NO message text,
// feedback, or rejection reason ever appears here or can reach a payload — the
// only dynamic parts are the allowlisted NAME placeholders (:campaign_name,
// :agency_name, :counterparty_name, :sender_name), injected untranslated and
// placed after a colon/dash/parenthesis so no inflection of a name is needed.
// If a body's name is missing at send time the body is dropped and the title
// alone is sent.
return [
    'assignment_invited' => [
        'title' => 'Нова покана за кампания',
        'body' => 'Поканени сте: :campaign_name',
    ],
    'assignment_invited_candidate' => [
        'title' => 'Покана като кандидат',
        'body' => 'При условие че марката одобри: :campaign_name',
    ],
    'assignment_not_selected' => [
        'title' => 'Новини за кампания',
        'body' => 'Не сте избрани за тази кампания: :campaign_name',
    ],
    'assignment_revision_requested' => [
        'title' => 'Заявени корекции',
        'body' => 'Заявени промени по вашата чернова: :campaign_name',
    ],
    'assignment_draft_approved' => [
        'title' => 'Черновата е одобрена',
        'body' => 'Вашата чернова е одобрена: :campaign_name',
    ],
    'assignment_draft_rejected' => [
        'title' => 'Черновата е отхвърлена',
        'body' => 'Вашата чернова е отхвърлена: :campaign_name',
    ],
    'assignment_completed_on_approval' => [
        'title' => 'Кампанията е завършена',
        'body' => 'Завършена: :campaign_name',
    ],
    'assignment_offer_edited' => [
        'title' => 'Офертата е актуализирана',
        'body' => 'Офертата за :campaign_name беше актуализирана',
    ],
    'assignment_manually_verified' => [
        'title' => 'Публикацията е потвърдена',
        'body' => 'Вашата публикация е потвърдена: :campaign_name',
    ],
    'message_received_by_creator' => [
        'title' => 'Ново съобщение',
        'body' => 'От :sender_name — :campaign_name',
    ],
    'message_relationship_received_by_creator' => [
        'title' => 'Ново съобщение',
        'body' => 'От :sender_name (:agency_name)',
    ],
    'campaign_application_accepted' => [
        'title' => 'Кандидатурата е приета',
        'body' => 'Приета от :agency_name — :campaign_name',
    ],
    'campaign_job_posted' => [
        'title' => 'Налична е нова кампания',
        'body' => 'Ново от :agency_name: :campaign_name',
    ],
    'creator_approved' => [
        'title' => 'Вие сте одобрени',
        'body' => 'Вашият акаунт на създател е одобрен. Отворете приложението, за да започнете.',
    ],
    'creator_rejected' => [
        'title' => 'Новини за вашата кандидатура',
        'body' => 'Отворете приложението за подробности.',
    ],
    'agency_creator_relation_admin_connected' => [
        'title' => 'Свързани сте с агенция',
        'body' => 'Връзката е установена: :agency_name',
    ],
    'agency_creator_relation_disconnected' => [
        'title' => 'Връзката с агенцията приключи',
        'body' => 'Връзката приключи: :counterparty_name',
    ],
    'handoff_brief_sent' => [
        'title' => 'Вашият бриф е готов',
        'body' => 'Отворете брифа: :campaign_name',
    ],
    'handoff_brief_updated' => [
        'title' => 'Вашият бриф беше актуализиран',
        'body' => 'Погледнете го: :campaign_name',
    ],
    'handoff_reminder_sent' => [
        'title' => 'Напомняне',
        'body' => 'Отворете брифа: :campaign_name',
    ],
    'handoff_reminder_sent_ack' => [
        'title' => 'Потвърдете брифа до утре',
        'body' => 'Отворете брифа: :campaign_name',
    ],
    'handoff_reminder_sent_film' => [
        'title' => 'Снимането е до утре',
        'body' => 'Отворете брифа: :campaign_name',
    ],
    'handoff_reminder_sent_upload' => [
        'title' => 'Качването е до утре',
        'body' => 'Отворете брифа: :campaign_name',
    ],
    'handoff_ack_overdue' => [
        'title' => 'Моля, потвърдете брифа си',
        'body' => 'Крайният срок е изтекъл: :campaign_name',
    ],
    'handoff_footage_creator' => [
        'title' => 'Вашите кадри',
        'body' => 'Отворете брифа: :campaign_name',
    ],
    'handoff_footage_creator_refilm' => [
        'title' => 'Моля, заснемете отново клип',
        'body' => 'Отворете брифа: :campaign_name',
    ],
    'handoff_footage_creator_approved' => [
        'title' => 'Вашите кадри са одобрени',
        'body' => 'Благодарим ви: :campaign_name',
    ],
    'handoff_footage_creator_film_passed' => [
        'title' => 'Срокът за заснемане изтече',
        'body' => 'Отворете брифа: :campaign_name',
    ],
    'handoff_footage_creator_upload_passed' => [
        'title' => 'Срокът за качване изтече',
        'body' => 'Отворете брифа: :campaign_name',
    ],
];
