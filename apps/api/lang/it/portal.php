<?php

declare(strict_types=1);

return [
    'invitation' => [
        'subject' => 'Ora puoi vedere :brand su Catalyst',
        'greeting' => 'Ciao,',
        'body' => ':agency ti ha dato accesso al portale di :brand su Catalyst. Qui condivide con te il suo lavoro.',
        'cta' => 'Apri il portale',
        'how' => 'Per accedere, apri il portale e digita questo indirizzo e-mail. Ti invieremo un codice ogni volta.',
        'ignore' => 'Se non te lo aspettavi, ignora questa e-mail. Non succede nulla finché non apri il portale e non accedi.',
        'subject_colleague' => 'Sei stato invitato al portale di :brand su Catalyst',
        'heading' => 'Sei invitato al portale di :brand',
        'body_colleague' => 'Qualcuno di :brand ti ha invitato al portale di :brand su Catalyst, dove :agency condivide il suo lavoro con te.',
        'first_step' => 'Il tuo primo passo: compila il questionario di onboarding così potremo iniziare con la tua strategia.',
    ],
    'code' => [
        'subject' => 'Il tuo codice di accesso per :brand',
        'intro' => 'Il tuo codice è:',
        'expiry' => 'Vale per :minutes minuti e una sola volta. Se non lo hai richiesto, ignora questa e-mail: senza il codice nessuno può accedere.',
    ],
    'work_ready' => [
        'subject' => 'C\'è del nuovo lavoro per :brand su Catalyst',
        'body' => ':agency ha condiviso nuovo lavoro per :brand su Catalyst. Apri il portale per vederlo.',
    ],
    // PL-6X.1: the questionnaire invitation and the agency's activity mail. Machine-written translation.
    'questionnaire' => [
        'invite' => [
            'subject' => 'Rispondi al questionario di :brand, per favore',
            'body' => ':agency ha preparato su Catalyst un breve questionario per :brand, per conoscere meglio te e il tuo prodotto.',
            'step' => 'Il questionario è il primo passo. Puoi rispondere un po\' alla volta: le risposte vengono salvate man mano.',
        ],
        'activity' => [
            'greeting' => 'Ciao :name,',
            'cta' => 'Apri le risposte',
            'footer' => 'Ricevi questa e-mail a causa delle tue impostazioni di notifica in Catalyst.',
            'submitted' => [
                'subject' => ':brand ha inviato il questionario iniziale',
                'body' => 'Le persone di :brand hanno inviato il loro questionario. Apri le risposte per leggerlo.',
            ],
            'changed' => [
                'subject' => ':brand ha modificato le sue risposte',
                'body' => 'Le persone di :brand hanno modificato le loro risposte dopo l\'invio. Apri le risposte per vedere le modifiche.',
            ],
            'comment' => [
                'subject' => ':brand ha commentato il questionario',
                'body' => 'Qualcuno di :brand ha scritto un commento sul questionario. Apri le risposte per leggerlo.',
            ],
        ],
    ],
    // PL-6X.2: the colleague invitation, the first step and the "file requested" mail. Machine-written translation.
    'file_request' => [
        'subject' => ':brand: serve un file',
        'body' => 'La tua agenzia ha chiesto un file per :brand. Apri il portale per vedere cosa serve e caricalo.',
    ],
];
