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
];
