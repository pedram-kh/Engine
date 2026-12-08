<?php

declare(strict_types=1);

// PL-7.1: the one mail of video editing ("a job was assigned to you"). No brand, creator or script name, no note, no date.
return [
    'greeting' => 'Hello :name,',
    'job_assigned' => [
        'subject' => 'A new editing job for you',
        'body' => 'An editing job has been assigned to you. Open it to see the script, the approved footage and the spec.',
    ],
    'cta' => 'Open the job',
];
