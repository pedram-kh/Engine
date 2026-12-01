<?php

declare(strict_types=1);

// PL-5.1 S10: the agency e-mail "your client has been active on a wave". Never carries text a client wrote.
return [
    'subject' => 'Nová aktivita od :brand ve vlně :wave',
    'greeting' => 'Ahoj :name,',
    'body' => 'Lidé z :brand odpověděli nebo okomentovali vlnu „:wave“. Otevři ji a uvidíš, co je nového.',
    'cta' => 'Otevřít vlnu',
    'footer' => 'Dostaneš nejvýše jeden takový e-mail za 30 minut pro každou vlnu. Můžeš je vypnout v nastavení oznámení.',
];
