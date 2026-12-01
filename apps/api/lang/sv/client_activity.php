<?php

declare(strict_types=1);

// PL-5.1 S10: the agency e-mail "your client has been active on a wave". Never carries text a client wrote.
return [
    'subject' => 'Ny aktivitet från :brand i :wave',
    'greeting' => 'Hej :name,',
    'body' => 'Personerna hos :brand har svarat på eller kommenterat vågen ”:wave”. Öppna den för att se vad som är nytt.',
    'cta' => 'Öppna vågen',
    'footer' => 'Du får högst ett sådant e-postmeddelande per våg på 30 minuter. Du kan stänga av dem i dina aviseringsinställningar.',
];
