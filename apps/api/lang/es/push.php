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
        'title' => 'Nueva invitación a una campaña',
        'body' => 'Tienes una invitación: :campaign_name',
    ],
    'assignment_invited_candidate' => [
        'title' => 'Invitación como candidato/a',
        'body' => 'Sujeto a la aprobación de la marca: :campaign_name',
    ],
    'assignment_not_selected' => [
        'title' => 'Novedad de campaña',
        'body' => 'No seleccionado para esta campaña: :campaign_name',
    ],
    'assignment_revision_requested' => [
        'title' => 'Revisiones solicitadas',
        'body' => 'Cambios solicitados en tu borrador: :campaign_name',
    ],
    'assignment_draft_approved' => [
        'title' => 'Borrador aprobado',
        'body' => 'Tu borrador fue aprobado: :campaign_name',
    ],
    'assignment_draft_rejected' => [
        'title' => 'Borrador rechazado',
        'body' => 'Tu borrador fue rechazado: :campaign_name',
    ],
    'assignment_completed_on_approval' => [
        'title' => 'Campaña completada',
        'body' => 'Completada: :campaign_name',
    ],
    'assignment_offer_edited' => [
        'title' => 'Oferta actualizada',
        'body' => 'La oferta de :campaign_name se ha actualizado',
    ],
    'assignment_manually_verified' => [
        'title' => 'Publicación verificada',
        'body' => 'Tu publicación fue verificada: :campaign_name',
    ],
    'message_received_by_creator' => [
        'title' => 'Nuevo mensaje',
        'body' => 'De :sender_name — :campaign_name',
    ],
    'message_relationship_received_by_creator' => [
        'title' => 'Nuevo mensaje',
        'body' => 'De :sender_name (:agency_name)',
    ],
    'campaign_application_accepted' => [
        'title' => 'Solicitud aceptada',
        'body' => 'Aceptada por :agency_name — :campaign_name',
    ],
    'campaign_job_posted' => [
        'title' => 'Nueva campaña disponible',
        'body' => 'Novedad de :agency_name: :campaign_name',
    ],
    'creator_approved' => [
        'title' => 'Cuenta aprobada',
        'body' => 'Tu cuenta de creador fue aprobada. Abre la app para empezar.',
    ],
    'creator_rejected' => [
        'title' => 'Novedades sobre tu solicitud',
        'body' => 'Abre la app para ver los detalles.',
    ],
    'agency_creator_relation_admin_connected' => [
        'title' => 'Conectado con una agencia',
        'body' => 'Ya estás conectado: :agency_name',
    ],
    'agency_creator_relation_disconnected' => [
        'title' => 'Conexión con la agencia finalizada',
        'body' => 'Conexión finalizada: :counterparty_name',
    ],
    'handoff_brief_sent' => [
        'title' => 'Tu briefing está listo',
        'body' => 'Abre tu briefing: :campaign_name',
    ],
    'handoff_brief_updated' => [
        'title' => 'Tu briefing se ha actualizado',
        'body' => 'Échale un vistazo: :campaign_name',
    ],
    'handoff_reminder_sent' => [
        'title' => 'Recordatorio',
        'body' => 'Abre tu briefing: :campaign_name',
    ],
    'handoff_reminder_sent_ack' => [
        'title' => 'Confirma tu briefing antes de mañana',
        'body' => 'Abre tu briefing: :campaign_name',
    ],
    'handoff_reminder_sent_film' => [
        'title' => 'El rodaje vence mañana',
        'body' => 'Abre tu briefing: :campaign_name',
    ],
    'handoff_reminder_sent_upload' => [
        'title' => 'La subida vence mañana',
        'body' => 'Abre tu briefing: :campaign_name',
    ],
    'handoff_ack_overdue' => [
        'title' => 'Por favor, confirma tu briefing',
        'body' => 'La fecha ya ha pasado: :campaign_name',
    ],
    'handoff_footage_creator' => [
        'title' => 'Tu material',
        'body' => 'Abre tu briefing: :campaign_name',
    ],
    'handoff_footage_creator_refilm' => [
        'title' => 'Vuelve a grabar un clip',
        'body' => 'Abre tu briefing: :campaign_name',
    ],
    'handoff_footage_creator_approved' => [
        'title' => 'Tu material está aprobado',
        'body' => 'Gracias: :campaign_name',
    ],
    'handoff_footage_creator_film_passed' => [
        'title' => 'Ha pasado la fecha de grabación',
        'body' => 'Abre tu briefing: :campaign_name',
    ],
    'handoff_footage_creator_upload_passed' => [
        'title' => 'Ha pasado la fecha de subida',
        'body' => 'Abre tu briefing: :campaign_name',
    ],
];
