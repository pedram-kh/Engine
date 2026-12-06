<?php

declare(strict_types=1);

return [
    'invitation' => [
        'subject' => 'Du kannst jetzt :brand auf Catalyst sehen',
        'greeting' => 'Hallo,',
        'body' => ':agency hat dir Zugang zum Portal von :brand auf Catalyst gegeben. Hier teilt das Team seine Arbeit mit dir.',
        'cta' => 'Portal öffnen',
        'how' => 'Öffne zum Anmelden das Portal und gib diese E-Mail-Adresse ein. Wir senden dir jedes Mal einen Code.',
        'ignore' => 'Falls du das nicht erwartet hast, ignoriere diese E-Mail. Es passiert nichts, solange du das Portal nicht öffnest und dich anmeldest.',
        'subject_colleague' => 'Sie wurden zum :brand-Portal auf Catalyst eingeladen',
        'heading' => 'Sie sind zum :brand-Portal eingeladen',
        'body_colleague' => 'Jemand bei :brand hat Sie zum :brand-Portal auf Catalyst eingeladen, wo :agency seine Arbeit mit Ihnen teilt.',
        'first_step' => 'Ihr erster Schritt: Füllen Sie den Onboarding-Fragebogen aus, damit wir mit Ihrer Strategie beginnen können.',
    ],
    'code' => [
        'subject' => 'Dein Anmeldecode für :brand',
        'intro' => 'Dein Code lautet:',
        'expiry' => 'Er gilt :minutes Minuten und nur einmal. Wenn du ihn nicht angefordert hast, ignoriere diese E-Mail: Ohne den Code kann sich niemand anmelden.',
    ],
    'work_ready' => [
        'subject' => 'Neue Arbeit für :brand wartet auf Catalyst auf dich',
        'body' => ':agency hat neue Arbeit für :brand auf Catalyst geteilt. Öffne das Portal, um sie anzusehen.',
    ],
    // PL-6X.1: the questionnaire invitation and the agency's activity mail. Machine-written translation.
    'questionnaire' => [
        'invite' => [
            'subject' => 'Bitte beantworten Sie den Fragebogen für :brand',
            'body' => ':agency hat auf Catalyst einen kurzen Fragebogen für :brand angelegt, um Sie und Ihr Produkt besser kennenzulernen.',
            'step' => 'Der Fragebogen ist der erste Schritt. Sie können ihn nach und nach beantworten: Ihre Antworten werden laufend gespeichert.',
        ],
        'activity' => [
            'greeting' => 'Hallo :name,',
            'cta' => 'Antworten öffnen',
            'footer' => 'Sie erhalten diese E-Mail aufgrund Ihrer Benachrichtigungseinstellungen in Catalyst.',
            'submitted' => [
                'subject' => ':brand hat den Fragebogen abgeschickt',
                'body' => 'Die Mitarbeitenden von :brand haben ihren Fragebogen abgeschickt. Öffnen Sie die Antworten, um ihn zu lesen.',
            ],
            'changed' => [
                'subject' => ':brand hat seine Antworten geändert',
                'body' => 'Die Mitarbeitenden von :brand haben ihre Antworten nach dem Absenden geändert. Öffnen Sie die Antworten, um die Änderungen zu sehen.',
            ],
            'comment' => [
                'subject' => ':brand hat den Fragebogen kommentiert',
                'body' => 'Jemand bei :brand hat einen Kommentar zum Fragebogen geschrieben. Öffnen Sie die Antworten, um ihn zu lesen.',
            ],
        ],
    ],
    // PL-6X.2: the colleague invitation, the first step and the "file requested" mail. Machine-written translation.
    'file_request' => [
        'subject' => ':brand: Eine Datei wird benötigt',
        'body' => 'Ihre Agentur hat eine Datei für :brand angefordert. Öffnen Sie das Portal, um zu sehen, was benötigt wird, und laden Sie sie hoch.',
    ],
];
