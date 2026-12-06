<?php

declare(strict_types=1);

return [
    'invitation' => [
        'subject' => 'Je kunt nu :brand bekijken op Catalyst',
        'greeting' => 'Hallo,',
        'body' => ':agency heeft je toegang gegeven tot het :brand-portaal op Catalyst. Hier delen ze hun werk met je.',
        'cta' => 'Open het portaal',
        'how' => 'Om in te loggen open je het portaal en typ je dit e-mailadres. We sturen je elke keer een code.',
        'ignore' => 'Verwachtte je dit niet, negeer deze e-mail dan. Er gebeurt niets tenzij je het portaal opent en inlogt.',
        'subject_colleague' => 'Je bent uitgenodigd voor het portaal van :brand op Catalyst',
        'heading' => 'Je bent uitgenodigd voor het portaal van :brand',
        'body_colleague' => 'Iemand van :brand heeft je uitgenodigd voor het portaal van :brand op Catalyst, waar :agency haar werk met je deelt.',
        'first_step' => 'Je eerste stap: vul de onboardingvragenlijst in, zodat we aan je strategie kunnen beginnen.',
    ],
    'code' => [
        'subject' => 'Je inlogcode voor :brand',
        'intro' => 'Je code is:',
        'expiry' => 'Hij werkt :minutes minuten en slechts één keer. Heb je er niet om gevraagd, negeer deze e-mail dan: zonder de code kan niemand inloggen.',
    ],
    'work_ready' => [
        'subject' => 'Er is nieuw werk voor :brand op Catalyst',
        'body' => ':agency heeft nieuw werk voor :brand gedeeld op Catalyst. Open het portaal om het te bekijken.',
    ],
    // PL-6X.1: the questionnaire invitation and the agency's activity mail. Machine-written translation.
    'questionnaire' => [
        'invite' => [
            'subject' => 'Beantwoord de vragenlijst voor :brand',
            'body' => ':agency heeft op Catalyst een korte vragenlijst voor :brand klaargezet, om jou en je product beter te leren kennen.',
            'step' => 'De vragenlijst is de eerste stap. Je kunt stukje bij beetje antwoorden: je antwoorden worden onderweg bewaard.',
        ],
        'activity' => [
            'greeting' => 'Hallo :name,',
            'cta' => 'Antwoorden openen',
            'footer' => 'Je krijgt deze e-mail vanwege je meldingsinstellingen in Catalyst.',
            'submitted' => [
                'subject' => ':brand heeft de startvragenlijst ingediend',
                'body' => 'De mensen van :brand hebben hun vragenlijst verstuurd. Open de antwoorden om hem te lezen.',
            ],
            'changed' => [
                'subject' => ':brand heeft antwoorden gewijzigd',
                'body' => 'De mensen van :brand hebben hun antwoorden na het versturen gewijzigd. Open de antwoorden om de wijzigingen te zien.',
            ],
            'comment' => [
                'subject' => ':brand heeft op de vragenlijst gereageerd',
                'body' => 'Iemand van :brand heeft een opmerking bij de vragenlijst geplaatst. Open de antwoorden om die te lezen.',
            ],
        ],
    ],
    // PL-6X.2: the colleague invitation, the first step and the "file requested" mail. Machine-written translation.
    'file_request' => [
        'subject' => ':brand: er is een bestand nodig',
        'body' => 'Je bureau heeft een bestand gevraagd voor :brand. Open het portaal om te zien wat er nodig is en upload het.',
    ],
];
