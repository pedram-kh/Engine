<?php

declare(strict_types=1);

// PL-5.1 S10: the agency e-mail "your client has been active on a wave". Never carries text a client wrote.
return [
    'subject' => 'Nova dejavnost od :brand v valu :wave',
    'greeting' => 'Živjo, :name,',
    'body' => 'Ljudje iz :brand so odgovorili na val »:wave« ali ga komentirali. Odpri ga in poglej, kaj je novega.',
    'cta' => 'Odpri val',
    'footer' => 'Za vsak val dobiš največ eno takšno e-pošto na 30 minut. Izklopiš jih lahko v nastavitvah obvestil.',
];
