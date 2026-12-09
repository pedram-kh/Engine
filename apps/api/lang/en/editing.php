<?php

declare(strict_types=1);

// PL-7.1: the first mail of video editing ("a job was assigned to you"). No brand, creator or script name, no note, no date.
return [
    'greeting' => 'Hello :name,',
    'job_assigned' => [
        'subject' => 'A new editing job for you',
        'body' => 'An editing job has been assigned to you. Open it to see the script, the approved footage and the spec.',
    ],
    'cta' => 'Open the job',
    // PL-7.3: the mail to the editor when a reviewer asks for changes (once per round). No brand, creator, comment or note text.
    'changes_requested' => [
        'subject' => 'Changes were requested on your editing job',
        'body' => 'The agency watched your edits and asked for changes. Open the revisions to see what to fix, then upload new versions and resubmit.',
        'cta' => 'Open the revisions',
    ],
];
