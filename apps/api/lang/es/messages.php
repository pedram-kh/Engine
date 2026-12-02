<?php

declare(strict_types=1);

return [
    'system' => [
        'assignment' => [
            'contracted' => 'Se ha firmado el contrato: puede comenzar la producción.',
            'contracted_without_contract' => 'Puede comenzar la producción.',
            'contracted_as_candidate' => 'Aceptado como candidato/a, sujeto a la aprobación de la marca.',
            'draft_submitted' => 'Se ha enviado un borrador para revisión.',
            'draft_approved' => 'El borrador se ha aprobado.',
            'revision_requested' => 'Se han solicitado revisiones del borrador.',
            'draft_rejected' => 'El borrador se ha rechazado.',
            'posted_by_creator' => 'El creador ha marcado el contenido como publicado.',
            'live_verified' => 'La publicación en directo se ha verificado.',
            'manually_verified' => 'La publicación se ha verificado manualmente.',
            'resubmit_requested' => 'Se ha solicitado un reenvío.',
            'payment_released' => 'Se ha liberado el pago.',
        ],
    ],

    'digest' => [
        'subject' => 'Tienes mensajes sin leer',
        'greeting' => 'Hola :name:',
        'intro' => 'Tienes :count mensaje(s) sin leer en :threads conversación(es).',
        'cta' => 'Abrir tus mensajes',
        'thread_line' => ':campaign con :counterparty: :count sin leer',
        'unknown_campaign' => 'una campaña',
        'unknown_counterparty' => 'alguien',
    ],

    'new_message' => [
        'subject_campaign' => 'Nuevo mensaje sobre :counterparty',
        'subject_relationship' => 'Nuevo mensaje de :counterparty',
        'greeting' => 'Hola :name:',
        'body_campaign' => ':sender te ha enviado un nuevo mensaje sobre ":counterparty".',
        'body_relationship' => ':sender de :counterparty te ha enviado un nuevo mensaje.',
        'cta' => 'Abrir la conversación',
    ],

    // PL-6.1 (P2): the agency may not write to a creator who has not been told yet.
    'creator_not_revealed' => 'A este creador aún no se le ha avisado. Sabrá de ti cuando se envíe el briefing o cuando le digas que no ha sido seleccionado.',
];
