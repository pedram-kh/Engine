<?php

declare(strict_types=1);

// PL-5.1 S10: the agency e-mail "your client has been active on a wave". Never carries text a client wrote.
return [
    'subject' => 'Nová aktivita od :brand vo vlne :wave',
    'greeting' => 'Ahoj :name,',
    'body' => 'Ľudia z :brand odpovedali alebo okomentovali vlnu „:wave“. Otvor ju a uvidíš, čo je nové.',
    'cta' => 'Otvoriť vlnu',
    'footer' => 'Dostaneš najviac jeden takýto e-mail za 30 minút pre každú vlnu. Môžeš ich vypnúť v nastaveniach oznámení.',
];
