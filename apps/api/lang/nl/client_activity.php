<?php

declare(strict_types=1);

// PL-5.1 S10: the agency e-mail "your client has been active on a wave". Never carries text a client wrote.
return [
    'subject' => 'Nieuwe activiteit van :brand op :wave',
    'greeting' => 'Hoi :name,',
    'body' => 'De mensen van :brand hebben geantwoord op of gereageerd bij de golf ":wave". Open hem om te zien wat er nieuw is.',
    'cta' => 'Open de golf',
    'footer' => 'Je krijgt per golf hoogstens één van deze e-mails per 30 minuten. Je kunt ze uitzetten in je meldingsinstellingen.',
];
