<?php

declare(strict_types=1);

return [
    'invitation' => [
        'subject' => 'Sada možete vidjeti :brand na Catalystu',
        'greeting' => 'Pozdrav,',
        'body' => ':agency vam je omogućila pristup portalu :brand na Catalystu. Ovdje s vama dijele svoj rad.',
        'cta' => 'Otvori portal',
        'how' => 'Za prijavu otvorite portal i upišite ovu e-adresu. Svaki put poslat ćemo vam kod.',
        'ignore' => 'Ako niste očekivali ovu poruku, zanemarite je. Ništa se neće dogoditi osim ako ne otvorite portal i prijavite se.',
        'subject_colleague' => 'Pozvani ste na portal :brand na Catalystu',
        'heading' => 'Pozvani ste na portal :brand',
        'body_colleague' => 'Netko iz :brand pozvao vas je na portal :brand na Catalystu, gdje :agency dijeli svoj rad s vama.',
        'first_step' => 'Vaš prvi korak: ispunite uvodni upitnik kako bismo mogli započeti s vašom strategijom.',
    ],
    'code' => [
        'subject' => 'Vaš kod za prijavu za :brand',
        'intro' => 'Vaš kod je:',
        'expiry' => 'Vrijedi :minutes minuta i samo jednom. Ako ga niste zatražili, zanemarite ovu poruku: nitko se ne može prijaviti bez koda.',
    ],
    'work_ready' => [
        'subject' => 'Na Catalystu vas čeka novi rad za :brand',
        'body' => ':agency je podijelio novi rad za :brand na Catalystu. Otvorite portal da ga pogledate.',
    ],
    // PL-6X.1: the questionnaire invitation and the agency's activity mail. Machine-written translation.
    'questionnaire' => [
        'invite' => [
            'subject' => 'Molimo ispunite upitnik za :brand',
            'body' => ':agency je na Catalystu pripremio kratak upitnik za :brand kako bi bolje upoznao vas i vaš proizvod.',
            'step' => 'Upitnik je prvi korak. Možete odgovarati malo po malo: odgovori se spremaju usput.',
        ],
        'activity' => [
            'greeting' => 'Pozdrav, :name,',
            'cta' => 'Otvori odgovore',
            'footer' => 'Ovu e-poruku primate zbog svojih postavki obavijesti u Catalystu.',
            'submitted' => [
                'subject' => ':brand je poslao uvodni upitnik',
                'body' => 'Ljudi iz :brand poslali su svoj upitnik. Otvorite odgovore da ga pročitate.',
            ],
            'changed' => [
                'subject' => ':brand je promijenio odgovore',
                'body' => 'Ljudi iz :brand promijenili su svoje odgovore nakon slanja. Otvorite odgovore da vidite promjene.',
            ],
            'comment' => [
                'subject' => ':brand je komentirao upitnik',
                'body' => 'Netko iz :brand napisao je komentar na upitnik. Otvorite odgovore da ga pročitate.',
            ],
        ],
    ],
    // PL-6X.2: the colleague invitation, the first step and the "file requested" mail. Machine-written translation.
    'file_request' => [
        'subject' => ':brand: potrebna je datoteka',
        'body' => 'Vaša agencija zatražila je datoteku za :brand. Otvorite portal da vidite što je potrebno i učitajte je.',
    ],
];
