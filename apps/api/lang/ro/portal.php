<?php

declare(strict_types=1);

return [
    'invitation' => [
        'subject' => 'Acum poți vedea :brand pe Catalyst',
        'greeting' => 'Bună,',
        'body' => ':agency ți-a oferit acces la portalul :brand de pe Catalyst. Aici își împărtășește munca cu tine.',
        'cta' => 'Deschide portalul',
        'how' => 'Pentru a te autentifica, deschide portalul și introdu această adresă de e-mail. Îți vom trimite un cod de fiecare dată.',
        'ignore' => 'Dacă nu te așteptai la acest mesaj, ignoră-l. Nu se întâmplă nimic dacă nu deschizi portalul și nu te autentifici.',
        'subject_colleague' => 'Ai fost invitat în portalul :brand pe Catalyst',
        'heading' => 'Ești invitat în portalul :brand',
        'body_colleague' => 'Cineva de la :brand te-a invitat în portalul :brand pe Catalyst, unde :agency își împărtășește munca cu tine.',
        'first_step' => 'Primul tău pas: completează chestionarul de integrare, ca să putem începe strategia ta.',
    ],
    'code' => [
        'subject' => 'Codul tău de autentificare pentru :brand',
        'intro' => 'Codul tău este:',
        'expiry' => 'Este valabil :minutes minute și doar o dată. Dacă nu l-ai cerut, ignoră acest e-mail: fără cod nimeni nu se poate autentifica.',
    ],
    'work_ready' => [
        'subject' => 'Te așteaptă lucru nou pentru :brand pe Catalyst',
        'body' => ':agency a partajat lucru nou pentru :brand pe Catalyst. Deschide portalul ca să îl vezi.',
    ],
    // PL-6X.1: the questionnaire invitation and the agency's activity mail. Machine-written translation.
    'questionnaire' => [
        'invite' => [
            'subject' => 'Vă rugăm să completați chestionarul pentru :brand',
            'body' => ':agency a pregătit în Catalyst un scurt chestionar pentru :brand, pentru a vă cunoaște mai bine pe dumneavoastră și produsul dumneavoastră.',
            'step' => 'Chestionarul este primul pas. Puteți răspunde puțin câte puțin: răspunsurile se salvează pe parcurs.',
        ],
        'activity' => [
            'greeting' => 'Bună ziua, :name,',
            'cta' => 'Deschide răspunsurile',
            'footer' => 'Primiți acest e-mail din cauza setărilor dumneavoastră de notificări din Catalyst.',
            'submitted' => [
                'subject' => ':brand a trimis chestionarul de început',
                'body' => 'Oamenii de la :brand și-au trimis chestionarul. Deschide răspunsurile ca să îl citești.',
            ],
            'changed' => [
                'subject' => ':brand și-a modificat răspunsurile',
                'body' => 'Oamenii de la :brand și-au schimbat răspunsurile după trimitere. Deschide răspunsurile ca să vezi modificările.',
            ],
            'comment' => [
                'subject' => ':brand a comentat chestionarul',
                'body' => 'Cineva de la :brand a scris un comentariu la chestionar. Deschide răspunsurile ca să îl citești.',
            ],
        ],
    ],
    // PL-6X.2: the colleague invitation, the first step and the "file requested" mail. Machine-written translation.
    'file_request' => [
        'subject' => ':brand: este nevoie de un fișier',
        'body' => 'Agenția ta a cerut un fișier pentru :brand. Deschide portalul ca să vezi ce este necesar și încarcă-l.',
    ],
];
