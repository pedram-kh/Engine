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
];
