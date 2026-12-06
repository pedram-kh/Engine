<?php

declare(strict_types=1);

return [
    'invitation' => [
        'subject' => 'Tagad vari redzēt :brand pakalpojumā Catalyst',
        'greeting' => 'Sveiki,',
        'body' => ':agency ir piešķīrusi tev piekļuvi :brand portālam pakalpojumā Catalyst. Šeit viņi dalās ar tevi savā darbā.',
        'cta' => 'Atvērt portālu',
        'how' => 'Lai pieteiktos, atver portālu un ievadi šo e-pasta adresi. Katru reizi nosūtīsim tev kodu.',
        'ignore' => 'Ja tu to negaidīji, ignorē šo e-pastu. Nekas nenotiks, kamēr neatvērsi portālu un nepieteiksies.',
        'subject_colleague' => 'Jūs uzaicināja uz :brand portālu Catalyst',
        'heading' => 'Jūs uzaicināja uz :brand portālu',
        'body_colleague' => 'Kāds no :brand uzaicināja jūs uz :brand portālu Catalyst, kurā :agency dalās ar savu darbu.',
        'first_step' => 'Jūsu pirmais solis: aizpildiet ievada anketu, lai varam sākt darbu pie jūsu stratēģijas.',
    ],
    'code' => [
        'subject' => 'Tavs pieteikšanās kods: :brand',
        'intro' => 'Tavs kods ir:',
        'expiry' => 'Tas derīgs :minutes minūtes un tikai vienu reizi. Ja tu to nepieprasīji, ignorē šo e-pastu: bez koda neviens nevar pieteikties.',
    ],
    'work_ready' => [
        'subject' => 'Catalyst jūs gaida jauns darbs zīmolam :brand',
        'body' => ':agency Catalyst ir kopīgojis jaunu darbu zīmolam :brand. Atveriet portālu, lai to redzētu.',
    ],
    // PL-6X.1: the questionnaire invitation and the agency's activity mail. Machine-written translation.
    'questionnaire' => [
        'invite' => [
            'subject' => 'Lūdzu, atbildiet uz :brand anketu',
            'body' => ':agency platformā Catalyst sagatavoja īsu anketu zīmolam :brand, lai labāk iepazītu jūs un jūsu produktu.',
            'step' => 'Anketa ir pirmais solis. Varat atbildēt pamazām: atbildes tiek saglabātas automātiski.',
        ],
        'activity' => [
            'greeting' => 'Sveiki, :name!',
            'cta' => 'Atvērt atbildes',
            'footer' => 'Jūs saņemat šo e-pastu savu Catalyst paziņojumu iestatījumu dēļ.',
            'submitted' => [
                'subject' => ':brand iesniedza ievada anketu',
                'body' => ':brand cilvēki iesniedza savu aptauju. Atveriet atbildes, lai to izlasītu.',
            ],
            'changed' => [
                'subject' => ':brand mainīja savas atbildes',
                'body' => ':brand cilvēki mainīja savas atbildes pēc iesniegšanas. Atveriet atbildes, lai redzētu izmaiņas.',
            ],
            'comment' => [
                'subject' => ':brand komentēja aptauju',
                'body' => 'Kāds no :brand uzrakstīja komentāru par aptauju. Atveriet atbildes, lai to izlasītu.',
            ],
        ],
    ],
    // PL-6X.2: the colleague invitation, the first step and the "file requested" mail. Machine-written translation.
    'file_request' => [
        'subject' => ':brand: nepieciešams fails',
        'body' => 'Jūsu aģentūra pieprasīja failu :brand vajadzībām. Atveriet portālu, lai redzētu, kas nepieciešams, un augšupielādējiet to.',
    ],
];
