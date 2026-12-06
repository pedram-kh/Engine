<?php

declare(strict_types=1);

return [
    'invitation' => [
        'subject' => 'Nüüd saad Catalystis vaadata brändi :brand',
        'greeting' => 'Tere,',
        'body' => ':agency andis sulle juurdepääsu Catalystis brändi :brand portaalile. Siin jagab ta sinuga oma tööd.',
        'cta' => 'Ava portaal',
        'how' => 'Sisselogimiseks ava portaal ja sisesta see e-posti aadress. Saadame sulle iga kord koodi.',
        'ignore' => 'Kui sa seda ei oodanud, ignoreeri seda e-kirja. Midagi ei juhtu, kui sa portaali ei ava ja sisse ei logi.',
        'subject_colleague' => 'Teid kutsuti Catalysti portaali :brand',
        'heading' => 'Teid on kutsutud portaali :brand',
        'body_colleague' => 'Keegi ettevõttest :brand kutsus teid Catalysti portaali :brand, kus :agency jagab teiega oma tööd.',
        'first_step' => 'Teie esimene samm: täitke sisseelamisküsimustik, et saaksime teie strateegiaga alustada.',
    ],
    'code' => [
        'subject' => 'Sinu sisselogimiskood: :brand',
        'intro' => 'Sinu kood on:',
        'expiry' => 'See kehtib :minutes minutit ja ainult üks kord. Kui sa seda ei küsinud, ignoreeri seda e-kirja: ilma koodita ei saa keegi sisse logida.',
    ],
    'work_ready' => [
        'subject' => 'Catalystis ootab sind uus töö brändile :brand',
        'body' => ':agency jagas Catalystis uut tööd brändile :brand. Ava portaal, et seda vaadata.',
    ],
    // PL-6X.1: the questionnaire invitation and the agency's activity mail. Machine-written translation.
    'questionnaire' => [
        'invite' => [
            'subject' => 'Palun vastake :brand küsimustikule',
            'body' => ':agency koostas Catalystis :brand jaoks lühikese küsimustiku, et teid ja teie toodet paremini tundma õppida.',
            'step' => 'Küsimustik on esimene samm. Võite vastata natuke kaupa: vastused salvestatakse jooksvalt.',
        ],
        'activity' => [
            'greeting' => 'Tere, :name!',
            'cta' => 'Ava vastused',
            'footer' => 'Saate selle e-kirja Catalysti teavitusseadete tõttu.',
            'submitted' => [
                'subject' => ':brand saatis sissejuhatava küsimustiku ära',
                'body' => ':brand inimesed saatsid oma küsimustiku ära. Ava vastused, et seda lugeda.',
            ],
            'changed' => [
                'subject' => ':brand muutis oma vastuseid',
                'body' => ':brand inimesed muutsid oma vastuseid pärast saatmist. Ava vastused, et muudatusi näha.',
            ],
            'comment' => [
                'subject' => ':brand kommenteeris küsimustikku',
                'body' => 'Keegi :brand juurest kirjutas küsimustikule kommentaari. Ava vastused, et seda lugeda.',
            ],
        ],
    ],
    // PL-6X.2: the colleague invitation, the first step and the "file requested" mail. Machine-written translation.
    'file_request' => [
        'subject' => ':brand: vaja on faili',
        'body' => 'Teie agentuur palus faili ettevõtte :brand jaoks. Avage portaal, et näha, mida vaja on, ja laadige see üles.',
    ],
];
