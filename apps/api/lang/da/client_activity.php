<?php

declare(strict_types=1);

// PL-5.1 S10: the agency e-mail "your client has been active on a wave". Never carries text a client wrote.
return [
    'subject' => 'Ny aktivitet fra :brand i :wave',
    'greeting' => 'Hej :name,',
    'body' => 'Folkene hos :brand har svaret på eller kommenteret bølgen ":wave". Åbn den for at se, hvad der er nyt.',
    'cta' => 'Åbn bølgen',
    'footer' => 'Du får højst én sådan e-mail hver 30. minut for hver bølge. Du kan slå dem fra i dine indstillinger for notifikationer.',
];
