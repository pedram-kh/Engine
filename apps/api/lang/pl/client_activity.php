<?php

declare(strict_types=1);

// PL-5.1 S10: the agency e-mail "your client has been active on a wave". Never carries text a client wrote.
return [
    'subject' => 'Nowa aktywność :brand w fali :wave',
    'greeting' => 'Cześć :name,',
    'body' => 'Osoby z :brand odpowiedziały lub skomentowały falę „:wave”. Otwórz ją, aby zobaczyć, co nowego.',
    'cta' => 'Otwórz falę',
    'footer' => 'Dostajesz co najwyżej jeden taki e-mail na 30 minut dla każdej fali. Możesz je wyłączyć w ustawieniach powiadomień.',
];
