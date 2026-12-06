<?php

declare(strict_types=1);

return [
    'invitation' => [
        'subject' => 'Teraz môžete vidieť :brand v Catalyste',
        'greeting' => 'Dobrý deň,',
        'body' => ':agency vám sprístupnila portál značky :brand v Catalyste. Tu s vami zdieľa svoju prácu.',
        'cta' => 'Otvoriť portál',
        'how' => 'Na prihlásenie otvorte portál a zadajte túto e-mailovú adresu. Zakaždým vám pošleme kód.',
        'ignore' => 'Ak ste to nečakali, ignorujte tento e-mail. Nič sa nestane, kým portál neotvoríte a neprihlásite sa.',
        'subject_colleague' => 'Boli ste pozvaný do portálu :brand v Catalyst',
        'heading' => 'Ste pozvaný do portálu :brand',
        'body_colleague' => 'Niekto z :brand vás pozval do portálu :brand v Catalyst, kde s vami :agency zdieľa svoju prácu.',
        'first_step' => 'Váš prvý krok: vyplňte úvodný dotazník, aby sme mohli začať pracovať na vašej stratégii.',
    ],
    'code' => [
        'subject' => 'Váš prihlasovací kód pre :brand',
        'intro' => 'Váš kód je:',
        'expiry' => 'Platí :minutes minút a iba raz. Ak ste oň nežiadali, ignorujte tento e-mail: bez kódu sa nikto neprihlási.',
    ],
    'work_ready' => [
        'subject' => 'Na Catalyste na vás čaká nová práca pre :brand',
        'body' => ':agency zdieľa novú prácu pre :brand na Catalyste. Otvorte portál a pozrite si ju.',
    ],
    // PL-6X.1: the questionnaire invitation and the agency's activity mail. Machine-written translation.
    'questionnaire' => [
        'invite' => [
            'subject' => 'Vyplňte, prosím, dotazník pre :brand',
            'body' => ':agency pripravila v Catalyst krátky dotazník pre :brand, aby vás a váš produkt lepšie spoznala.',
            'step' => 'Dotazník je prvý krok. Môžete odpovedať postupne: odpovede sa priebežne ukladajú.',
        ],
        'activity' => [
            'greeting' => 'Dobrý deň, :name,',
            'cta' => 'Otvoriť odpovede',
            'footer' => 'Tento e-mail dostávate kvôli svojim nastaveniam oznámení v Catalyst.',
            'submitted' => [
                'subject' => ':brand odoslala úvodný dotazník',
                'body' => 'Ľudia z :brand odoslali svoj dotazník. Otvorte odpovede a prečítajte si ich.',
            ],
            'changed' => [
                'subject' => ':brand zmenila odpovede',
                'body' => 'Ľudia z :brand zmenili svoje odpovede po odoslaní. Otvorte odpovede a pozrite si zmeny.',
            ],
            'comment' => [
                'subject' => ':brand okomentoval dotazník',
                'body' => 'Niekto z :brand napísal komentár k dotazníku. Otvorte odpovede a prečítajte si ho.',
            ],
        ],
    ],
    // PL-6X.2: the colleague invitation, the first step and the "file requested" mail. Machine-written translation.
    'file_request' => [
        'subject' => ':brand: je potrebný súbor',
        'body' => 'Vaša agentúra požiadala o súbor pre :brand. Otvorte portál, pozrite si, čo je potrebné, a nahrajte ho.',
    ],
];
