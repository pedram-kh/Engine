<?php

declare(strict_types=1);

// PL-5.1 S10: the agency e-mail "your client has been active on a wave". Never carries text a client wrote.
return [
    'subject' => 'Nouvelle activité de :brand sur :wave',
    'greeting' => 'Bonjour :name,',
    'body' => 'Les personnes de :brand ont répondu ou commenté la vague « :wave ». Ouvrez-la pour voir ce qui est nouveau.',
    'cta' => 'Ouvrir la vague',
    'footer' => 'Vous recevez au plus un de ces e-mails toutes les 30 minutes pour chaque vague. Vous pouvez les désactiver dans vos paramètres de notification.',
];
