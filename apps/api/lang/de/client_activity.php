<?php

declare(strict_types=1);

// PL-5.1 S10: the agency e-mail "your client has been active on a wave". Never carries text a client wrote.
return [
    'subject' => 'Neue Aktivität von :brand in :wave',
    'greeting' => 'Hallo :name,',
    'body' => 'Die Personen von :brand haben die Welle „:wave“ beantwortet oder kommentiert. Öffne sie, um zu sehen, was neu ist.',
    'cta' => 'Welle öffnen',
    'footer' => 'Du erhältst höchstens eine solche E-Mail alle 30 Minuten pro Welle. In den Benachrichtigungseinstellungen kannst du sie abschalten.',
];
