<?php

declare(strict_types=1);

// PL-8 Stage 1 Part 2 (plan §9): machine-written translation of lang/en/client_ads.php.
return [
    'ads_ready' => [
        'subject' => ':agency te ha enviado anuncios para revisar',
        'body' => ':agency te ha enviado anuncios para revisar en el lote «:batch». Abre el portal para verlos, comentarlos y decidir.',
        'cta' => 'Revisar los anuncios',
    ],
    'ads_updated' => [
        'subject' => 'Hay anuncios actualizados listos para revisar',
        'body' => 'Hay anuncios actualizados listos para revisar en el lote «:batch». Abre el portal para ver las nuevas versiones.',
    ],
    'count' => 'Anuncios por revisar: :count',
    'feedback' => [
        'subject' => ':brand ha enviado comentarios sobre :batch',
        'body' => ':brand ha enviado comentarios sobre el lote «:batch»: :approved aprobados, :changes con cambios solicitados.',
        'cta' => 'Abrir los comentarios',
    ],
    'editor_line' => 'Esta ronda incluye comentarios del cliente.',
];
