<?php

declare(strict_types=1);

// PL-6.2: the two mails of the hand-off ("brief received", "overdue"). No script text, date, note or reason is ever put in them.
return [
    'brief_sent' => [
        'subject' => 'Je briefing staat klaar: :campaign',
        'body' => 'Je briefing voor :campaign staat klaar. Open hem en laat ons weten dat je hem hebt gezien.',
    ],
    'ack_overdue' => [
        'subject' => 'Bevestig je briefing alsjeblieft: :campaign',
        'body' => 'De datum om je briefing voor :campaign te bevestigen is verstreken. Open hem en bevestig hem, of laat het het bureau weten als je niet kunt meedoen.',
    ],
    'cta' => 'Open de briefing',
];
