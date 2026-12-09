<?php

declare(strict_types=1);

// PL-7.1: the first mail of video editing ("a job was assigned to you"). No brand, creator or script name, no note, no date.
// Machine-written translation (PL-7.1), not reviewed by a native speaker.
return [
    'greeting' => 'Hej :name,',
    'job_assigned' => [
        'subject' => 'Ett nytt redigeringsjobb till dig',
        'body' => 'Du har tilldelats ett redigeringsjobb. Öppna det för att se manuset, det godkända materialet och specifikationen.',
    ],
    'cta' => 'Öppna jobbet',
    // Machine-written translation (PL-7.3), not reviewed by a native speaker.
    // PL-7.3: the mail to the editor when a reviewer asks for changes (once per round). No brand, creator, comment or note text.
    'changes_requested' => [
        'subject' => 'Ändringar har begärts i ditt redigeringsjobb',
        'body' => 'Byrån har tittat på din redigering och begärt ändringar. Öppna revisionerna för att se vad som ska rättas, ladda sedan upp nya versioner och skicka in igen.',
        'cta' => 'Öppna revisionerna',
    ],
];
