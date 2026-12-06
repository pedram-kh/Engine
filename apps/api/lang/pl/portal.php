<?php

declare(strict_types=1);

return [
    'invitation' => [
        'subject' => 'Możesz teraz zobaczyć :brand w Catalyst',
        'greeting' => 'Dzień dobry,',
        'body' => ':agency przyznała Ci dostęp do portalu :brand w Catalyst. Tutaj dzieli się z Tobą swoją pracą.',
        'cta' => 'Otwórz portal',
        'how' => 'Aby się zalogować, otwórz portal i wpisz ten adres e-mail. Za każdym razem wyślemy Ci kod.',
        'ignore' => 'Jeśli ta wiadomość jest dla Ciebie niespodzianką, zignoruj ją. Nic się nie stanie, dopóki nie otworzysz portalu i się nie zalogujesz.',
        'subject_colleague' => 'Zaproszono Cię do portalu :brand w Catalyst',
        'heading' => 'Zaproszono Cię do portalu :brand',
        'body_colleague' => 'Ktoś z :brand zaprosił Cię do portalu :brand w Catalyst, w którym :agency udostępnia Ci swoją pracę.',
        'first_step' => 'Twój pierwszy krok: wypełnij ankietę wprowadzającą, abyśmy mogli zacząć pracę nad Twoją strategią.',
    ],
    'code' => [
        'subject' => 'Twój kod logowania do :brand',
        'intro' => 'Twój kod to:',
        'expiry' => 'Działa przez :minutes minut i tylko raz. Jeśli o niego nie prosisz, zignoruj tę wiadomość: bez kodu nikt się nie zaloguje.',
    ],
    'work_ready' => [
        'subject' => 'Na Catalyst czeka na Ciebie nowa praca dla :brand',
        'body' => ':agency udostępnił(a) nową pracę dla :brand na Catalyst. Otwórz portal, aby ją zobaczyć.',
    ],
    // PL-6X.1: the questionnaire invitation and the agency's activity mail. Machine-written translation.
    'questionnaire' => [
        'invite' => [
            'subject' => 'Prosimy o wypełnienie ankiety dla :brand',
            'body' => ':agency przygotowała w Catalyst krótką ankietę dla :brand, aby lepiej poznać Ciebie i Twój produkt.',
            'step' => 'Ankieta to pierwszy krok. Możesz odpowiadać stopniowo: odpowiedzi zapisują się na bieżąco.',
        ],
        'activity' => [
            'greeting' => 'Cześć, :name,',
            'cta' => 'Otwórz odpowiedzi',
            'footer' => 'Otrzymujesz tę wiadomość z powodu swoich ustawień powiadomień w Catalyst.',
            'submitted' => [
                'subject' => ':brand wysłała ankietę wstępną',
                'body' => 'Osoby z :brand wysłały swoją ankietę. Otwórz odpowiedzi, aby ją przeczytać.',
            ],
            'changed' => [
                'subject' => ':brand zmieniła odpowiedzi',
                'body' => 'Osoby z :brand zmieniły swoje odpowiedzi po wysłaniu. Otwórz odpowiedzi, aby zobaczyć zmiany.',
            ],
            'comment' => [
                'subject' => ':brand skomentowała ankietę',
                'body' => 'Ktoś z :brand napisał komentarz do ankiety. Otwórz odpowiedzi, aby go przeczytać.',
            ],
        ],
    ],
    // PL-6X.2: the colleague invitation, the first step and the "file requested" mail. Machine-written translation.
    'file_request' => [
        'subject' => ':brand: potrzebny jest plik',
        'body' => 'Twoja agencja poprosiła o plik dla :brand. Otwórz portal, aby zobaczyć, czego potrzeba, i prześlij go.',
    ],
];
