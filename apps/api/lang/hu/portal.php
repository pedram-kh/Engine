<?php

declare(strict_types=1);

return [
    'invitation' => [
        'subject' => 'Mostantól láthatod a(z) :brand márkát a Catalystban',
        'greeting' => 'Üdvözlünk,',
        'body' => ':agency hozzáférést adott neked a(z) :brand portáljához a Catalystban. Itt osztja meg veled a munkáját.',
        'cta' => 'Portál megnyitása',
        'how' => 'A bejelentkezéshez nyisd meg a portált, és írd be ezt az e-mail-címet. Minden alkalommal küldünk neked egy kódot.',
        'ignore' => 'Ha nem számítottál erre, hagyd figyelmen kívül ezt az e-mailt. Nem történik semmi, amíg meg nem nyitod a portált és be nem jelentkezel.',
        'subject_colleague' => 'Meghívtak a(z) :brand portáljára a Catalysten',
        'heading' => 'Meghívást kapott a(z) :brand portáljára',
        'body_colleague' => 'A(z) :brand egyik munkatársa meghívta Önt a(z) :brand portáljára a Catalysten, ahol a(z) :agency megosztja Önnel a munkáját.',
        'first_step' => 'Az első lépés: töltse ki a bevezető kérdőívet, hogy elkezdhessük a stratégiáján dolgozni.',
    ],
    'code' => [
        'subject' => 'Bejelentkezési kódod ehhez: :brand',
        'intro' => 'A kódod:',
        'expiry' => ':minutes percig érvényes, és csak egyszer használható. Ha nem kérted, hagyd figyelmen kívül ezt az e-mailt: kód nélkül senki sem tud belépni.',
    ],
    'work_ready' => [
        'subject' => 'Új munka vár rád a Catalysten a(z) :brand számára',
        'body' => ':agency új munkát osztott meg a(z) :brand számára a Catalysten. Nyisd meg a portált, és nézd meg.',
    ],
    // PL-6X.1: the questionnaire invitation and the agency's activity mail. Machine-written translation.
    'questionnaire' => [
        'invite' => [
            'subject' => 'Kérjük, töltse ki a(z) :brand kérdőívét',
            'body' => 'A(z) :agency egy rövid kérdőívet készített a(z) :brand számára a Catalyston, hogy jobban megismerhesse Önt és a termékét.',
            'step' => 'A kérdőív az első lépés. Kitöltheti apránként: a válaszok menet közben mentődnek.',
        ],
        'activity' => [
            'greeting' => 'Üdvözöljük, :name!',
            'cta' => 'Válaszok megnyitása',
            'footer' => 'Ezt az e-mailt a Catalyst értesítési beállításai miatt kapja.',
            'submitted' => [
                'subject' => 'A(z) :brand elküldte a bevezető kérdőívet',
                'body' => 'A(z) :brand munkatársai elküldték a kérdőívüket. Nyissa meg a válaszokat az elolvasásához.',
            ],
            'changed' => [
                'subject' => 'A(z) :brand módosította a válaszait',
                'body' => 'A(z) :brand munkatársai a beküldés után módosították a válaszaikat. Nyissa meg a válaszokat a változások megtekintéséhez.',
            ],
            'comment' => [
                'subject' => 'A(z) :brand megjegyzést fűzött a kérdőívhez',
                'body' => 'A(z) :brand egyik munkatársa megjegyzést írt a kérdőívhez. Nyissa meg a válaszokat az elolvasásához.',
            ],
        ],
    ],
    // PL-6X.2: the colleague invitation, the first step and the "file requested" mail. Machine-written translation.
    'file_request' => [
        'subject' => ':brand: fájlra van szükség',
        'body' => 'Ügynöksége fájlt kért a(z) :brand számára. Nyissa meg a portált, hogy lássa, mire van szükség, és töltse fel.',
    ],
];
