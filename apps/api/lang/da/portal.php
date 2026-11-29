<?php

declare(strict_types=1);

return [
    'invitation' => [
        'subject' => 'Du kan nu se :brand på Catalyst',
        'greeting' => 'Hej,',
        'body' => ':agency har givet dig adgang til :brand-portalen på Catalyst. Her deler de deres arbejde med dig.',
        'cta' => 'Åbn portalen',
        'how' => 'For at logge ind skal du åbne portalen og skrive denne e-mailadresse. Vi sender dig en kode hver gang.',
        'ignore' => 'Hvis du ikke forventede dette, kan du ignorere e-mailen. Der sker intet, medmindre du åbner portalen og logger ind.',
    ],
    'code' => [
        'subject' => 'Din loginkode til :brand',
        'intro' => 'Din kode er:',
        'expiry' => 'Den virker i :minutes minutter og kun én gang. Hvis du ikke har bedt om den, kan du ignorere e-mailen: ingen kan logge ind uden koden.',
    ],
    'work_ready' => [
        'subject' => 'Der er nyt arbejde til dig for :brand på Catalyst',
        'body' => ':agency har delt nyt arbejde for :brand på Catalyst. Åbn portalen for at se det.',
    ],
];
