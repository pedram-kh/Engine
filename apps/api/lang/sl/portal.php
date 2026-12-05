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
            'cta' => 'Odpri blagovno znamko',
            'footer' => 'To e-pošto prejemate zaradi svojih nastavitev obvestil v Catalystu.',
            'submitted' => [
                'subject' => ':brand je oddala uvodni vprašalnik',
                'body' => 'Ljudje iz :brand so oddali svoj uvodni vprašalnik. Odprite blagovno znamko, da ga preberete.',
            ],
            'changed' => [
                'subject' => ':brand je spremenila odgovore',
                'body' => 'Ljudje iz :brand so po oddaji spremenili svoje odgovore. Odprite blagovno znamko, da vidite spremembe.',
            ],
        ],
    ],
];
