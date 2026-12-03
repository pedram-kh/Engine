<?php

declare(strict_types=1);

// PL-6.2: the two mails of the hand-off ("brief received", "overdue"). No script text, date, note or reason is ever put in them.
return [
    'brief_sent' => [
        'subject' => 'Briefingul tău este gata: :campaign',
        'body' => 'Briefingul tău pentru :campaign este gata. Deschide-l și spune-ne că l-ai văzut.',
    ],
    'ack_overdue' => [
        'subject' => 'Te rugăm să confirmi briefingul: :campaign',
        'body' => 'Data limită pentru confirmarea briefingului pentru :campaign a trecut. Deschide-l și confirmă-l sau anunță agenția dacă nu poți participa.',
    ],
    'cta' => 'Deschide briefingul',
];
