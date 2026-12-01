<?php

declare(strict_types=1);

// PL-5.1 S10: the agency e-mail "your client has been active on a wave". Never carries text a client wrote.
return [
    'subject' => 'Nueva actividad de :brand en :wave',
    'greeting' => 'Hola, :name:',
    'body' => 'Las personas de :brand han respondido o comentado en la oleada «:wave». Ábrela para ver qué hay de nuevo.',
    'cta' => 'Abrir la oleada',
    'footer' => 'Recibes como máximo uno de estos correos cada 30 minutos por oleada. Puedes desactivarlos en los ajustes de notificaciones.',
];
