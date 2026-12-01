<?php

declare(strict_types=1);

// PL-5.1 S10: the agency e-mail "your client has been active on a wave". Never carries text a client wrote.
return [
    'subject' => 'New activity from :brand on :wave',
    'greeting' => 'Hi :name,',
    'body' => 'The people at :brand answered or commented on the wave ":wave". Open it to see what is new.',
    'cta' => 'Open the wave',
    'footer' => 'You get at most one of these emails every 30 minutes for each wave. You can switch them off in your notification settings.',
];
