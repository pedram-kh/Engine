<?php

declare(strict_types=1);

return [
    'invitation' => [
        'subject' => 'You can now see :brand on Catalyst',
        'greeting' => 'Hello,',
        'body' => ':agency has given you access to the :brand portal on Catalyst. This is where they share their work with you.',
        'cta' => 'Open the portal',
        'how' => 'To sign in, open the portal and type this email address. We will send you a code each time.',
        'ignore' => 'If you were not expecting this, ignore this email. Nothing happens unless you open the portal and sign in.',
        'subject_colleague' => 'You were invited to the :brand portal on Catalyst',
        'heading' => 'You\'re invited to the :brand portal',
        'body_colleague' => 'Someone at :brand invited you to the :brand portal on Catalyst, where :agency shares its work with you.',
        'first_step' => 'Your first step: fill in the onboarding questionnaire so we can start on your strategy.',
    ],
    'code' => [
        'subject' => 'Your sign-in code for :brand',
        'intro' => 'Your code is:',
        'expiry' => 'It works for :minutes minutes and only once. If you did not ask for it, ignore this email: nobody can sign in without the code.',
    ],
    'work_ready' => [
        'subject' => 'There is new work for :brand to look at on Catalyst',
        'body' => ':agency has shared new work for :brand on Catalyst. Open the portal to see it.',
    ],
    // PL-6X.1: the questionnaire invitation and the agency's activity mail. Machine-written translation.
    'questionnaire' => [
        'invite' => [
            'subject' => 'Please answer the questionnaire for :brand',
            'body' => ':agency has set up a short questionnaire for :brand on Catalyst, so they can get to know you and your product.',
            'step' => 'The questionnaire is the first step. You can answer a little at a time: your answers are saved as you go.',
        ],
        'activity' => [
            'greeting' => 'Hello :name,',
            'cta' => 'Open the answers',
            'footer' => 'You are getting this email because of your notification settings in Catalyst.',
            'submitted' => [
                'subject' => ':brand submitted the onboarding questionnaire',
                'body' => 'The people at :brand have submitted their onboarding questionnaire. Open the answers to read it.',
            ],
            'changed' => [
                'subject' => ':brand changed their onboarding answers',
                'body' => 'The people at :brand changed their onboarding answers after submitting. Open the answers to read the changes.',
            ],
            'comment' => [
                'subject' => ':brand commented on the onboarding questionnaire',
                'body' => 'Someone at :brand wrote a comment on the onboarding questionnaire. Open the answers to read it.',
            ],
        ],
    ],
    // PL-6X.2: the colleague invitation, the first step and the "file requested" mail. Machine-written translation.
    'file_request' => [
        'subject' => ':brand: a file is needed',
        'body' => 'Your agency asked for a file for :brand. Open the portal to see what is needed and upload it.',
    ],
];
