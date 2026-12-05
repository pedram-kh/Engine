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
    // PL-6X.1: the questionnaire invitation and the agency's activity mail. Machine-written translation.
    'questionnaire' => [
        'invite' => [
            'subject' => 'Responda ao questionário de :brand, por favor',
            'body' => 'A :agency preparou no Catalyst um breve questionário para :brand, para conhecer melhor você e o seu produto.',
            'step' => 'O questionário é o primeiro passo. Pode responder aos poucos: as suas respostas são guardadas à medida que avança.',
        ],
        'activity' => [
            'greeting' => 'Olá, :name,',
            'cta' => 'Abrir a marca',
            'footer' => 'Recebe este e-mail devido às suas definições de notificações no Catalyst.',
            'submitted' => [
                'subject' => ':brand enviou o questionário inicial',
                'body' => 'A equipa de :brand enviou o seu questionário inicial. Abra a marca para o ler.',
            ],
            'changed' => [
                'subject' => ':brand alterou as suas respostas',
                'body' => 'A equipa de :brand alterou as respostas depois de as enviar. Abra a marca para ver as alterações.',
            ],
        ],
    ],
];
