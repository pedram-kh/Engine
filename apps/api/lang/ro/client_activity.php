<?php

declare(strict_types=1);

// PL-5.1 S10: the agency e-mail "your client has been active on a wave". Never carries text a client wrote.
return [
    'subject' => 'Activitate nouă de la :brand în valul :wave',
    'greeting' => 'Salut, :name,',
    'body' => 'Oamenii de la :brand au răspuns sau au comentat valul „:wave”. Deschide-l ca să vezi ce e nou.',
    'cta' => 'Deschide valul',
    'footer' => 'Primești cel mult un astfel de e-mail la fiecare 30 de minute pentru fiecare val. Le poți dezactiva din setările de notificări.',
];
