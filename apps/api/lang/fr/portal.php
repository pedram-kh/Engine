<?php

declare(strict_types=1);

return [
    'invitation' => [
        'subject' => 'Vous pouvez désormais voir :brand sur Catalyst',
        'greeting' => 'Bonjour,',
        'body' => ':agency vous a donné accès au portail :brand sur Catalyst. C’est ici qu’elle partage son travail avec vous.',
        'cta' => 'Ouvrir le portail',
        'how' => 'Pour vous connecter, ouvrez le portail et saisissez cette adresse e-mail. Nous vous enverrons un code à chaque fois.',
        'ignore' => 'Si vous ne vous y attendiez pas, ignorez cet e-mail. Il ne se passe rien tant que vous n’ouvrez pas le portail et ne vous connectez pas.',
    ],
    'code' => [
        'subject' => 'Votre code de connexion pour :brand',
        'intro' => 'Votre code est :',
        'expiry' => 'Il est valable :minutes minutes et une seule fois. Si vous ne l’avez pas demandé, ignorez cet e-mail : personne ne peut se connecter sans le code.',
    ],
    'work_ready' => [
        'subject' => 'Du nouveau travail pour :brand vous attend sur Catalyst',
        'body' => ':agency a partagé du nouveau travail pour :brand sur Catalyst. Ouvrez le portail pour le voir.',
    ],
    // PL-6X.1: the questionnaire invitation and the agency's activity mail. Machine-written translation.
    'questionnaire' => [
        'invite' => [
            'subject' => 'Merci de répondre au questionnaire de :brand',
            'body' => ':agency a préparé sur Catalyst un court questionnaire pour :brand, afin de mieux vous connaître, vous et votre produit.',
            'step' => 'Le questionnaire est la première étape. Vous pouvez y répondre petit à petit : vos réponses sont enregistrées au fur et à mesure.',
        ],
        'activity' => [
            'greeting' => 'Bonjour :name,',
            'cta' => 'Ouvrir les réponses',
            'footer' => 'Vous recevez cet e-mail en raison de vos paramètres de notification dans Catalyst.',
            'submitted' => [
                'subject' => ':brand a envoyé le questionnaire d\'accueil',
                'body' => 'Les personnes de :brand ont envoyé leur questionnaire. Ouvrez les réponses pour le lire.',
            ],
            'changed' => [
                'subject' => ':brand a modifié ses réponses',
                'body' => 'Les personnes de :brand ont modifié leurs réponses après l\'envoi. Ouvrez les réponses pour voir les changements.',
            ],
            'comment' => [
                'subject' => ':brand a commenté le questionnaire',
                'body' => 'Quelqu\'un de :brand a écrit un commentaire sur le questionnaire. Ouvrez les réponses pour le lire.',
            ],
        ],
    ],
];
