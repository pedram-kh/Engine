<?php

declare(strict_types=1);

return [
    'invitation' => [
        'subject' => 'Du kan nu se :brand på Catalyst',
        'greeting' => 'Hej,',
        'body' => ':agency har givet dig adgang til :brand-portalen på Catalyst. Her deler de deres arbejde med dig.',
        'cta' => 'Åbn portalen',
        'how' => 'For at logge ind skal du åbne portalen og skrive denne e-mailadresse. Vi sender dig en kode hver gang.',
        'ignore' => 'Hvis du ikke forventede dette, kan du ignorere e-mailen. Der sker intet, medmindre du åbner portalen og logger ind.',
    ],
    'code' => [
        'subject' => 'Din loginkode til :brand',
        'intro' => 'Din kode er:',
        'expiry' => 'Den virker i :minutes minutter og kun én gang. Hvis du ikke har bedt om den, kan du ignorere e-mailen: ingen kan logge ind uden koden.',
    ],
    'work_ready' => [
        'subject' => 'Der er nyt arbejde til dig for :brand på Catalyst',
        'body' => ':agency har delt nyt arbejde for :brand på Catalyst. Åbn portalen for at se det.',
    ],
    // PL-6X.1: the questionnaire invitation and the agency's activity mail. Machine-written translation.
    'questionnaire' => [
        'invite' => [
            'subject' => 'Udfyld venligst spørgeskemaet for :brand',
            'body' => ':agency har oprettet et kort spørgeskema for :brand på Catalyst, så de kan lære dig og dit produkt at kende.',
            'step' => 'Spørgeskemaet er det første trin. Du kan svare lidt ad gangen: dine svar gemmes undervejs.',
        ],
        'activity' => [
            'greeting' => 'Hej :name,',
            'cta' => 'Åbn svarene',
            'footer' => 'Du får denne e-mail på grund af dine indstillinger for notifikationer i Catalyst.',
            'submitted' => [
                'subject' => ':brand har indsendt spørgeskemaet',
                'body' => 'Folkene hos :brand har sendt deres spørgeskema. Åbn svarene for at læse det.',
            ],
            'changed' => [
                'subject' => ':brand har ændret sine svar',
                'body' => 'Folkene hos :brand har ændret deres svar efter indsendelsen. Åbn svarene for at se ændringerne.',
            ],
            'comment' => [
                'subject' => ':brand har kommenteret spørgeskemaet',
                'body' => 'Én hos :brand har skrevet en kommentar til spørgeskemaet. Åbn svarene for at læse den.',
            ],
        ],
    ],
];
