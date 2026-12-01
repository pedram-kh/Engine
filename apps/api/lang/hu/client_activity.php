<?php

declare(strict_types=1);

// PL-5.1 S10: the agency e-mail "your client has been active on a wave". Never carries text a client wrote.
return [
    'subject' => 'Új aktivitás a :brand részéről a(z) :wave hullámban',
    'greeting' => 'Szia :name!',
    'body' => 'A :brand emberei válaszoltak vagy hozzászóltak a(z) „:wave” hullámhoz. Nyisd meg, hogy lásd, mi az újdonság.',
    'cta' => 'Hullám megnyitása',
    'footer' => 'Hullámonként legfeljebb 30 percenként kapsz egy ilyen e-mailt. Az értesítési beállításokban kikapcsolhatod őket.',
];
