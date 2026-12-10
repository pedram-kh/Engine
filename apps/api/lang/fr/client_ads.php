<?php

declare(strict_types=1);

// PL-8 Stage 1 Part 2 (plan §9): machine-written translation of lang/en/client_ads.php.
return [
    'ads_ready' => [
        'subject' => ':agency vous a envoyé des publicités à valider',
        'body' => ':agency vous a envoyé des publicités à valider dans le lot « :batch ». Ouvrez le portail pour les regarder, commenter et décider.',
        'cta' => 'Voir les publicités',
    ],
    'ads_updated' => [
        'subject' => 'Des publicités mises à jour attendent votre validation',
        'body' => 'Des publicités mises à jour attendent votre validation dans le lot « :batch ». Ouvrez le portail pour regarder les nouvelles versions.',
    ],
    'count' => 'Publicités à valider : :count',
    'feedback' => [
        'subject' => ':brand a envoyé un retour sur :batch',
        'body' => ':brand a envoyé un retour sur le lot « :batch » : :approved approuvées, :changes avec des modifications demandées.',
        'cta' => 'Ouvrir le retour',
    ],
    'editor_line' => 'Cette série inclut les retours du client.',
];
