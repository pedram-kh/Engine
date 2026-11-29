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
];
