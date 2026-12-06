<?php

declare(strict_types=1);

return [
    'invitation' => [
        'subject' => 'Dabar gali matyti :brand platformoje „Catalyst“',
        'greeting' => 'Sveiki,',
        'body' => ':agency suteikė tau prieigą prie :brand portalo platformoje „Catalyst“. Čia jie dalijasi savo darbu su tavimi.',
        'cta' => 'Atidaryti portalą',
        'how' => 'Norėdamas prisijungti, atidaryk portalą ir įvesk šį el. pašto adresą. Kaskart atsiųsime tau kodą.',
        'ignore' => 'Jei to nesitikėjai, ignoruok šį laišką. Nieko neįvyks, kol neatidarysi portalo ir neprisijungsi.',
        'subject_colleague' => 'Jus pakvietė į :brand portalą „Catalyst“',
        'heading' => 'Jus pakvietė į :brand portalą',
        'body_colleague' => 'Kažkas iš :brand pakvietė jus į :brand portalą „Catalyst“, kuriame :agency dalijasi savo darbu su jumis.',
        'first_step' => 'Pirmas žingsnis: užpildykite įvadinį klausimyną, kad galėtume pradėti dirbti su jūsų strategija.',
    ],
    'code' => [
        'subject' => 'Tavo prisijungimo kodas: :brand',
        'intro' => 'Tavo kodas:',
        'expiry' => 'Jis galioja :minutes min. ir tik vieną kartą. Jei jo neprašei, ignoruok šį laišką: be kodo niekas negali prisijungti.',
    ],
    'work_ready' => [
        'subject' => 'Catalyst jūsų laukia nauji darbai :brand',
        'body' => ':agency Catalyst pasidalijo naujais darbais :brand. Atidarykite portalą, kad juos pamatytumėte.',
    ],
    // PL-6X.1: the questionnaire invitation and the agency's activity mail. Machine-written translation.
    'questionnaire' => [
        'invite' => [
            'subject' => 'Prašome atsakyti į :brand klausimyną',
            'body' => ':agency „Catalyst“ sukūrė trumpą klausimyną :brand, kad geriau pažintų jus ir jūsų produktą.',
            'step' => 'Klausimynas yra pirmasis žingsnis. Galite atsakyti po truputį: atsakymai išsaugomi automatiškai.',
        ],
        'activity' => [
            'greeting' => 'Sveiki, :name,',
            'cta' => 'Atidaryti atsakymus',
            'footer' => 'Šį el. laišką gaunate dėl savo pranešimų nustatymų „Catalyst“.',
            'submitted' => [
                'subject' => ':brand pateikė įvadinį klausimyną',
                'body' => ':brand žmonės išsiuntė savo klausimyną. Atidarykite atsakymus, kad jį perskaitytumėte.',
            ],
            'changed' => [
                'subject' => ':brand pakeitė savo atsakymus',
                'body' => ':brand žmonės pakeitė savo atsakymus po išsiuntimo. Atidarykite atsakymus, kad pamatytumėte pakeitimus.',
            ],
            'comment' => [
                'subject' => ':brand pakomentavo klausimyną',
                'body' => 'Kažkas iš :brand parašė komentarą apie klausimyną. Atidarykite atsakymus, kad jį perskaitytumėte.',
            ],
        ],
    ],
    // PL-6X.2: the colleague invitation, the first step and the "file requested" mail. Machine-written translation.
    'file_request' => [
        'subject' => ':brand: reikia failo',
        'body' => 'Jūsų agentūra paprašė failo :brand. Atidarykite portalą, kad pamatytumėte, ko reikia, ir įkelkite jį.',
    ],
];
