<?php

declare(strict_types=1);

return [
    'invitation' => [
        'subject' => 'Je kunt nu :brand bekijken op Catalyst',
        'greeting' => 'Hallo,',
        'body' => ':agency heeft je toegang gegeven tot het :brand-portaal op Catalyst. Hier delen ze hun werk met je.',
        'cta' => 'Open het portaal',
        'how' => 'Om in te loggen open je het portaal en typ je dit e-mailadres. We sturen je elke keer een code.',
        'ignore' => 'Verwachtte je dit niet, negeer deze e-mail dan. Er gebeurt niets tenzij je het portaal opent en inlogt.',
    ],
    'code' => [
        'subject' => 'Je inlogcode voor :brand',
        'intro' => 'Je code is:',
        'expiry' => 'Hij werkt :minutes minuten en slechts één keer. Heb je er niet om gevraagd, negeer deze e-mail dan: zonder de code kan niemand inloggen.',
    ],
    'work_ready' => [
        'subject' => 'Er is nieuw werk voor :brand op Catalyst',
        'body' => ':agency heeft nieuw werk voor :brand gedeeld op Catalyst. Open het portaal om het te bekijken.',
    ],
];
