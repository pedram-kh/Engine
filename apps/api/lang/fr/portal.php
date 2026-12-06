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
        'subject_colleague' => 'Vous êtes invité(e) sur le portail de :brand dans Catalyst',
        'heading' => 'Vous êtes invité(e) sur le portail de :brand',
        'body_colleague' => 'Quelqu\'un chez :brand vous a invité(e) sur le portail de :brand dans Catalyst, où :agency partage son travail avec vous.',
        'first_step' => 'Votre première étape : remplissez le questionnaire d\'accueil pour que nous puissions commencer votre stratégie.',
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
    // PL-6X.2: the colleague invitation, the first step and the "file requested" mail. Machine-written translation.
    'file_request' => [
        'subject' => ':brand : un fichier est nécessaire',
        'body' => 'Votre agence a demandé un fichier pour :brand. Ouvrez le portail pour voir ce qui est nécessaire et le téléverser.',
    ],
];
