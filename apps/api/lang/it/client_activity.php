<?php

declare(strict_types=1);

// PL-5.1 S10: the agency e-mail "your client has been active on a wave". Never carries text a client wrote.
return [
    'subject' => 'Nuova attività di :brand su :wave',
    'greeting' => 'Ciao :name,',
    'body' => 'Le persone di :brand hanno risposto o commentato l\'ondata «:wave». Aprila per vedere cosa c\'è di nuovo.',
    'cta' => 'Apri l\'ondata',
    'footer' => 'Ricevi al massimo una di queste e-mail ogni 30 minuti per ogni ondata. Puoi disattivarle nelle impostazioni delle notifiche.',
];
