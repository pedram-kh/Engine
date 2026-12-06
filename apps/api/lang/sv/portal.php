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
        'subject_colleague' => 'Du har blivit inbjuden till :brand-portalen på Catalyst',
        'heading' => 'Du är inbjuden till :brand-portalen',
        'body_colleague' => 'Någon på :brand har bjudit in dig till :brand-portalen på Catalyst, där :agency delar sitt arbete med dig.',
        'first_step' => 'Ditt första steg: fyll i introduktionsenkäten så att vi kan komma igång med din strategi.',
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
    // PL-6X.1: the questionnaire invitation and the agency's activity mail. Machine-written translation.
    'questionnaire' => [
        'invite' => [
            'subject' => 'Svara på frågeformuläret för :brand',
            'body' => ':agency har skapat ett kort frågeformulär för :brand i Catalyst för att lära känna dig och din produkt.',
            'step' => 'Frågeformuläret är det första steget. Du kan svara lite i taget: dina svar sparas löpande.',
        ],
        'activity' => [
            'greeting' => 'Hej :name,',
            'cta' => 'Öppna svaren',
            'footer' => 'Du får det här e-postmeddelandet på grund av dina aviseringsinställningar i Catalyst.',
            'submitted' => [
                'subject' => ':brand har skickat in introduktionsformuläret',
                'body' => 'Personerna på :brand har skickat in sitt frågeformulär. Öppna svaren för att läsa det.',
            ],
            'changed' => [
                'subject' => ':brand har ändrat sina svar',
                'body' => 'Personerna på :brand har ändrat sina svar efter att de skickats in. Öppna svaren för att se ändringarna.',
            ],
            'comment' => [
                'subject' => ':brand har kommenterat frågeformuläret',
                'body' => 'Någon på :brand har skrivit en kommentar till frågeformuläret. Öppna svaren för att läsa den.',
            ],
        ],
    ],
    // PL-6X.2: the colleague invitation, the first step and the "file requested" mail. Machine-written translation.
    'file_request' => [
        'subject' => ':brand: en fil behövs',
        'body' => 'Din byrå har bett om en fil för :brand. Öppna portalen för att se vad som behövs och ladda upp den.',
    ],
];
