<?php

declare(strict_types=1);

return [
    'invitation' => [
        'subject' => 'Ya puedes ver :brand en Catalyst',
        'greeting' => 'Hola,',
        'body' => ':agency te ha dado acceso al portal de :brand en Catalyst. Aquí comparte su trabajo contigo.',
        'cta' => 'Abrir el portal',
        'how' => 'Para iniciar sesión, abre el portal y escribe esta dirección de correo. Te enviaremos un código cada vez.',
        'ignore' => 'Si no esperabas esto, ignora este correo. No pasa nada a menos que abras el portal e inicies sesión.',
    ],
    'code' => [
        'subject' => 'Tu código de acceso para :brand',
        'intro' => 'Tu código es:',
        'expiry' => 'Funciona durante :minutes minutos y solo una vez. Si no lo pediste, ignora este correo: nadie puede entrar sin el código.',
    ],
    'work_ready' => [
        'subject' => 'Hay trabajo nuevo de :brand esperándote en Catalyst',
        'body' => ':agency ha compartido trabajo nuevo de :brand en Catalyst. Abre el portal para verlo.',
    ],
];
