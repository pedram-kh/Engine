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
];
