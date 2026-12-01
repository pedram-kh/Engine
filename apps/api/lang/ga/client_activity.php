<?php

declare(strict_types=1);

// PL-5.1 S10: the agency e-mail "your client has been active on a wave". Never carries text a client wrote.
return [
    'subject' => 'Gníomhaíocht nua ó :brand ar :wave',
    'greeting' => 'Dia duit, :name,',
    'body' => 'D\'fhreagair nó rinne na daoine ag :brand trácht ar an tonn ":wave". Oscail í chun a fheiceáil cad atá nua.',
    'cta' => 'Oscail an tonn',
    'footer' => 'Gheobhaidh tú ceann amháin de na r-phoist seo ar a mhéad gach 30 nóiméad do gach tonn. Is féidir leat iad a mhúchadh i do shocruithe fógraí.',
];
