<?php

declare(strict_types=1);

// PL-5.1 S10: the agency e-mail "your client has been active on a wave". Never carries text a client wrote.
return [
    'subject' => 'Uus tegevus :brand poolt lainel :wave',
    'greeting' => 'Tere, :name,',
    'body' => 'Inimesed :brand juurest vastasid lainele „:wave“ või kommenteerisid seda. Ava see, et näha, mis on uut.',
    'cta' => 'Ava laine',
    'footer' => 'Saad iga laine kohta kuni ühe sellise e-kirja 30 minuti jooksul. Saad need välja lülitada teavituste seadetes.',
];
