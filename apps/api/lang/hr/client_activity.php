<?php

declare(strict_types=1);

// PL-5.1 S10: the agency e-mail "your client has been active on a wave". Never carries text a client wrote.
return [
    'subject' => 'Nova aktivnost od :brand u valu :wave',
    'greeting' => 'Bok :name,',
    'body' => 'Ljudi iz :brand odgovorili su ili komentirali val „:wave“. Otvori ga da vidiš što je novo.',
    'cta' => 'Otvori val',
    'footer' => 'Dobivaš najviše jedan takav e-mail svakih 30 minuta za svaki val. Možeš ih isključiti u postavkama obavijesti.',
];
