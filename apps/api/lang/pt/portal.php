<?php

declare(strict_types=1);

return [
    'invitation' => [
        'subject' => 'Já pode ver :brand no Catalyst',
        'greeting' => 'Olá,',
        'body' => ':agency deu-lhe acesso ao portal de :brand no Catalyst. É aqui que partilham o trabalho consigo.',
        'cta' => 'Abrir o portal',
        'how' => 'Para entrar, abra o portal e escreva este endereço de e-mail. Enviaremos um código sempre que entrar.',
        'ignore' => 'Se não estava à espera disto, ignore este e-mail. Nada acontece a menos que abra o portal e inicie sessão.',
    ],
    'code' => [
        'subject' => 'O seu código de acesso para :brand',
        'intro' => 'O seu código é:',
        'expiry' => 'É válido durante :minutes minutos e apenas uma vez. Se não o pediu, ignore este e-mail: ninguém consegue entrar sem o código.',
    ],
    'work_ready' => [
        'subject' => 'Há trabalho novo de :brand à sua espera no Catalyst',
        'body' => ':agency partilhou trabalho novo de :brand no Catalyst. Abra o portal para o ver.',
    ],
];
