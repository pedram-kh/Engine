<?php

declare(strict_types=1);

return [
    'invitation' => [
        'subject' => 'Du kan nu se :brand på Catalyst',
        'greeting' => 'Hej,',
        'body' => ':agency har gett dig tillgång till :brand-portalen på Catalyst. Här delar de sitt arbete med dig.',
        'cta' => 'Öppna portalen',
        'how' => 'Öppna portalen och skriv den här e-postadressen för att logga in. Vi skickar en kod varje gång.',
        'ignore' => 'Om du inte väntade dig detta kan du ignorera mejlet. Inget händer om du inte öppnar portalen och loggar in.',
    ],
    'code' => [
        'subject' => 'Din inloggningskod för :brand',
        'intro' => 'Din kod är:',
        'expiry' => 'Den fungerar i :minutes minuter och bara en gång. Om du inte bad om den kan du ignorera mejlet: ingen kan logga in utan koden.',
    ],
    'work_ready' => [
        'subject' => 'Nytt arbete för :brand väntar på dig på Catalyst',
        'body' => ':agency har delat nytt arbete för :brand på Catalyst. Öppna portalen för att se det.',
    ],
];
