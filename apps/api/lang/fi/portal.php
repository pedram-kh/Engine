<?php

declare(strict_types=1);

return [
    'invitation' => [
        'subject' => 'Voit nyt nähdä :brand Catalystissa',
        'greeting' => 'Hei,',
        'body' => ':agency on antanut sinulle pääsyn :brand-portaaliin Catalystissa. Täällä he jakavat työnsä kanssasi.',
        'cta' => 'Avaa portaali',
        'how' => 'Kirjaudu sisään avaamalla portaali ja kirjoittamalla tämä sähköpostiosoite. Lähetämme sinulle koodin joka kerta.',
        'ignore' => 'Jos et odottanut tätä, ohita viesti. Mitään ei tapahdu, ellet avaa portaalia ja kirjaudu sisään.',
        'subject_colleague' => 'Sinut on kutsuttu :brand-portaaliin Catalystissa',
        'heading' => 'Sinut on kutsuttu :brand-portaaliin',
        'body_colleague' => 'Joku yrityksestä :brand kutsui sinut :brand-portaaliin Catalystissa, jossa :agency jakaa työnsä kanssasi.',
        'first_step' => 'Ensimmäinen askeleesi: täytä perehdytyskysely, jotta voimme aloittaa strategiasi.',
    ],
    'code' => [
        'subject' => 'Kirjautumiskoodisi: :brand',
        'intro' => 'Koodisi on:',
        'expiry' => 'Se toimii :minutes minuuttia ja vain kerran. Jos et pyytänyt sitä, ohita viesti: ilman koodia kukaan ei pääse sisään.',
    ],
    'work_ready' => [
        'subject' => 'Catalystissa odottaa uutta työtä brändille :brand',
        'body' => ':agency on jakanut uutta työtä brändille :brand Catalystissa. Avaa portaali nähdäksesi sen.',
    ],
    // PL-6X.1: the questionnaire invitation and the agency's activity mail. Machine-written translation.
    'questionnaire' => [
        'invite' => [
            'subject' => 'Vastaa brändin :brand kyselyyn',
            'body' => ':agency on tehnyt Catalystiin lyhyen kyselyn brändille :brand tutustuakseen sinuun ja tuotteeseesi.',
            'step' => 'Kysely on ensimmäinen vaihe. Voit vastata vähän kerrallaan: vastauksesi tallentuvat sitä mukaa.',
        ],
        'activity' => [
            'greeting' => 'Hei :name,',
            'cta' => 'Avaa vastaukset',
            'footer' => 'Saat tämän sähköpostin Catalystin ilmoitusasetustesi vuoksi.',
            'submitted' => [
                'subject' => ':brand lähetti perehdytyskyselyn',
                'body' => ':brand-brändin väki lähetti kyselylomakkeensa. Avaa vastaukset lukeaksesi sen.',
            ],
            'changed' => [
                'subject' => ':brand muutti vastauksiaan',
                'body' => ':brand-brändin väki muutti vastauksiaan lähettämisen jälkeen. Avaa vastaukset nähdäksesi muutokset.',
            ],
            'comment' => [
                'subject' => ':brand kommentoi kyselylomaketta',
                'body' => 'Joku :brand-brändistä kirjoitti kommentin kyselylomakkeeseen. Avaa vastaukset lukeaksesi sen.',
            ],
        ],
    ],
    // PL-6X.2: the colleague invitation, the first step and the "file requested" mail. Machine-written translation.
    'file_request' => [
        'subject' => ':brand: tiedostoa tarvitaan',
        'body' => 'Toimistosi pyysi tiedostoa :brand-brändille. Avaa portaali nähdäksesi, mitä tarvitaan, ja lataa se.',
    ],
];
