<?php

declare(strict_types=1);

// PL-8 Stage 1 Part 2 (plan §9): the client ad review mails. Fixed texts: an agency, brand and batch NAME and numbers only; never a note,
// a comment, a person's name or a link to a file. 23 locales are machine-written.
return [
    'ads_ready' => [
        'subject' => ':agency has sent ads for your review',
        'body' => ':agency has sent ads for your review in the batch ":batch". Open the portal to watch them, comment and decide.',
        'cta' => 'Review the ads',
    ],
    'ads_updated' => [
        'subject' => 'Updated ads are ready for your review',
        'body' => 'Updated ads are ready for your review in the batch ":batch". Open the portal to watch the new versions.',
    ],
    'count' => 'Ads to review: :count',
    'feedback' => [
        'subject' => ':brand sent feedback on :batch',
        'body' => ':brand sent feedback on the batch ":batch": :approved approved, :changes with changes requested.',
        'cta' => 'Open the feedback',
    ],
    'editor_line' => 'This round includes feedback from the client.',
];
