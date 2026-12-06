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
        'subject_colleague' => 'Te han invitado al portal de :brand en Catalyst',
        'heading' => 'Te han invitado al portal de :brand',
        'body_colleague' => 'Alguien de :brand te ha invitado al portal de :brand en Catalyst, donde :agency comparte su trabajo contigo.',
        'first_step' => 'Tu primer paso: rellena el cuestionario de incorporación para que podamos empezar con tu estrategia.',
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
    // PL-6X.1: the questionnaire invitation and the agency's activity mail. Machine-written translation.
    'questionnaire' => [
        'invite' => [
            'subject' => 'Responde al cuestionario de :brand, por favor',
            'body' => ':agency ha preparado en Catalyst un breve cuestionario para :brand, para conocerte mejor a ti y a tu producto.',
            'step' => 'El cuestionario es el primer paso. Puedes responder poco a poco: tus respuestas se guardan sobre la marcha.',
        ],
        'activity' => [
            'greeting' => 'Hola, :name:',
            'cta' => 'Abrir las respuestas',
            'footer' => 'Recibes este correo por tus ajustes de notificaciones en Catalyst.',
            'submitted' => [
                'subject' => ':brand ha enviado el cuestionario inicial',
                'body' => 'Las personas de :brand han enviado su cuestionario. Abre las respuestas para leerlo.',
            ],
            'changed' => [
                'subject' => ':brand ha cambiado sus respuestas',
                'body' => 'Las personas de :brand han cambiado sus respuestas después de enviarlas. Abre las respuestas para ver los cambios.',
            ],
            'comment' => [
                'subject' => ':brand ha comentado el cuestionario',
                'body' => 'Alguien de :brand ha escrito un comentario en el cuestionario. Abre las respuestas para leerlo.',
            ],
        ],
    ],
    // PL-6X.2: the colleague invitation, the first step and the "file requested" mail. Machine-written translation.
    'file_request' => [
        'subject' => ':brand: se necesita un archivo',
        'body' => 'Tu agencia ha pedido un archivo para :brand. Abre el portal para ver qué se necesita y súbelo.',
    ],
];
