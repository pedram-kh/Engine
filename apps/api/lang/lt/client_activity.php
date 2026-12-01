<?php

declare(strict_types=1);

// PL-5.1 S10: the agency e-mail "your client has been active on a wave". Never carries text a client wrote.
return [
    'subject' => 'Nauja :brand veikla bangoje :wave',
    'greeting' => 'Sveiki, :name,',
    'body' => 'Žmonės iš :brand atsakė į bangą „:wave“ arba ją pakomentavo. Atidarykite ją, kad pamatytumėte, kas nauja.',
    'cta' => 'Atidaryti bangą',
    'footer' => 'Gausite daugiausia vieną tokį el. laišką per 30 minučių kiekvienai bangai. Galite juos išjungti pranešimų nustatymuose.',
];
