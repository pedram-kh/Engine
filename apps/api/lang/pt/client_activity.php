<?php

declare(strict_types=1);

// PL-5.1 S10: the agency e-mail "your client has been active on a wave". Never carries text a client wrote.
return [
    'subject' => 'Nova atividade de :brand em :wave',
    'greeting' => 'Olá, :name,',
    'body' => 'As pessoas de :brand responderam ou comentaram a vaga «:wave». Abre-a para ver o que há de novo.',
    'cta' => 'Abrir a vaga',
    'footer' => 'Recebes no máximo um destes e-mails a cada 30 minutos por vaga. Podes desativá-los nas definições de notificações.',
];
