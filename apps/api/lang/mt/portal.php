<?php

declare(strict_types=1);

return [
    'invitation' => [
        'subject' => 'Issa tista’ tara :brand fuq Catalyst',
        'greeting' => 'Bongu,',
        'body' => ':agency taha aċċess għall-portal ta’ :brand fuq Catalyst. Hawnhekk jaqsmu x-xogħol tagħhom miegħek.',
        'cta' => 'Iftaħ il-portal',
        'how' => 'Biex tidħol, iftaħ il-portal u ikteb dan l-indirizz tal-email. Nibagħtulek kodiċi kull darba.',
        'ignore' => 'Jekk ma kontx qed tistenna dan, injora din l-email. Xejn ma jiġri sakemm ma tiftaħx il-portal u ma tidħolx.',
        'subject_colleague' => 'Ġejt mistieden fil-portal ta\' :brand fuq Catalyst',
        'heading' => 'Int mistieden fil-portal ta\' :brand',
        'body_colleague' => 'Xi ħadd f\':brand stiednek fil-portal ta\' :brand fuq Catalyst, fejn :agency taqsam xogħolha miegħek.',
        'first_step' => 'L-ewwel pass tiegħek: imla l-kwestjonarju tal-introduzzjoni biex inkunu nistgħu nibdew bl-istrateġija tiegħek.',
    ],
    'code' => [
        'subject' => 'Il-kodiċi tad-dħul tiegħek għal :brand',
        'intro' => 'Il-kodiċi tiegħek huwa:',
        'expiry' => 'Jaħdem għal :minutes minuti u darba biss. Jekk ma talabtux, injora din l-email: ħadd ma jista’ jidħol mingħajr il-kodiċi.',
    ],
    'work_ready' => [
        'subject' => 'Hemm xogħol ġdid għal :brand fuq Catalyst',
        'body' => ':agency qasam xogħol ġdid għal :brand fuq Catalyst. Iftaħ il-portal biex tarah.',
    ],
    // PL-6X.1: the questionnaire invitation and the agency's activity mail. Machine-written translation.
    'questionnaire' => [
        'invite' => [
            'subject' => 'Jekk jogħġbok wieġeb il-kwestjonarju ta\' :brand',
            'body' => ':agency ħejjiet kwestjonarju qasir għal :brand fuq Catalyst, biex tkun taf aħjar lilek u lill-prodott tiegħek.',
            'step' => 'Il-kwestjonarju huwa l-ewwel pass. Tista\' twieġeb ftit ftit: it-tweġibiet tiegħek jinħażnu waqt li tkompli.',
        ],
        'activity' => [
            'greeting' => 'Bonġu :name,',
            'cta' => 'Iftaħ it-tweġibiet',
            'footer' => 'Qed tirċievi din l-email minħabba s-settings tan-notifiki tiegħek f\'Catalyst.',
            'submitted' => [
                'subject' => ':brand ibgħat il-kwestjonarju tal-introduzzjoni',
                'body' => 'In-nies ta\' :brand bagħtu l-kwestjonarju tagħhom. Iftaħ it-tweġibiet biex taqrah.',
            ],
            'changed' => [
                'subject' => ':brand biddel it-tweġibiet tiegħu',
                'body' => 'In-nies ta\' :brand biddlu t-tweġibiet tagħhom wara li bagħtuhom. Iftaħ it-tweġibiet biex tara l-bidliet.',
            ],
            'comment' => [
                'subject' => ':brand ikkummenta fuq il-kwestjonarju',
                'body' => 'Xi ħadd minn :brand kiteb kummentarju fuq il-kwestjonarju. Iftaħ it-tweġibiet biex taqrah.',
            ],
        ],
    ],
    // PL-6X.2: the colleague invitation, the first step and the "file requested" mail. Machine-written translation.
    'file_request' => [
        'subject' => ':brand: meħtieġ fajl',
        'body' => 'L-aġenzija tiegħek talbet fajl għal :brand. Iftaħ il-portal biex tara x\'inhu meħtieġ u tellgħu.',
    ],
];
