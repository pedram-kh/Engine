<?php

declare(strict_types=1);

return [
    'invitation' => [
        'subject' => 'Zdaj lahko vidite :brand v Catalystu',
        'greeting' => 'Pozdravljeni,',
        'body' => ':agency vam je omogočila dostop do portala :brand v Catalystu. Tu z vami deli svoje delo.',
        'cta' => 'Odpri portal',
        'how' => 'Za prijavo odprite portal in vpišite ta e-poštni naslov. Vsakič vam bomo poslali kodo.',
        'ignore' => 'Če tega niste pričakovali, prezrite to sporočilo. Nič se ne zgodi, dokler ne odprete portala in se ne prijavite.',
        'subject_colleague' => 'Povabljeni ste v portal :brand v Catalystu',
        'heading' => 'Povabljeni ste v portal :brand',
        'body_colleague' => 'Nekdo iz :brand vas je povabil v portal :brand v Catalystu, kjer :agency z vami deli svoje delo.',
        'first_step' => 'Vaš prvi korak: izpolnite uvodni vprašalnik, da lahko začnemo z vašo strategijo.',
    ],
    'code' => [
        'subject' => 'Vaša koda za prijavo za :brand',
        'intro' => 'Vaša koda je:',
        'expiry' => 'Velja :minutes minut in samo enkrat. Če je niste zahtevali, prezrite to sporočilo: brez kode se nihče ne more prijaviti.',
    ],
    'work_ready' => [
        'subject' => 'Na Catalystu vas čaka novo delo za :brand',
        'body' => ':agency je delil novo delo za :brand na Catalystu. Odprite portal, da si ga ogledate.',
    ],
    // PL-6X.1: the questionnaire invitation and the agency's activity mail. Machine-written translation.
    'questionnaire' => [
        'invite' => [
            'subject' => 'Prosimo, izpolnite vprašalnik za :brand',
            'body' => ':agency je v Catalystu pripravila kratek vprašalnik za :brand, da bi bolje spoznala vas in vaš izdelek.',
            'step' => 'Vprašalnik je prvi korak. Odgovarjate lahko postopoma: odgovori se sproti shranjujejo.',
        ],
        'activity' => [
            'greeting' => 'Pozdravljeni, :name,',
            'cta' => 'Odpri odgovore',
            'footer' => 'To e-pošto prejemate zaradi svojih nastavitev obvestil v Catalystu.',
            'submitted' => [
                'subject' => ':brand je oddala uvodni vprašalnik',
                'body' => 'Ljudje iz :brand so poslali svoj vprašalnik. Odprite odgovore, da ga preberete.',
            ],
            'changed' => [
                'subject' => ':brand je spremenila odgovore',
                'body' => 'Ljudje iz :brand so po pošiljanju spremenili svoje odgovore. Odprite odgovore, da vidite spremembe.',
            ],
            'comment' => [
                'subject' => ':brand je komentiral vprašalnik',
                'body' => 'Nekdo iz :brand je napisal komentar k vprašalniku. Odprite odgovore, da ga preberete.',
            ],
        ],
    ],
    // PL-6X.2: the colleague invitation, the first step and the "file requested" mail. Machine-written translation.
    'file_request' => [
        'subject' => ':brand: potrebna je datoteka',
        'body' => 'Vaša agencija je zaprosila za datoteko za :brand. Odprite portal, da vidite, kaj je potrebno, in jo naložite.',
    ],
];
