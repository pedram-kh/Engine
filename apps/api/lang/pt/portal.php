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
        'subject_colleague' => 'Foi convidado para o portal de :brand no Catalyst',
        'heading' => 'Foi convidado para o portal de :brand',
        'body_colleague' => 'Alguém da :brand convidou-o para o portal de :brand no Catalyst, onde a :agency partilha o seu trabalho consigo.',
        'first_step' => 'O seu primeiro passo: preencha o questionário de integração para podermos começar a sua estratégia.',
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
            'cta' => 'Abrir as respostas',
            'footer' => 'Recebe este e-mail devido às suas definições de notificações no Catalyst.',
            'submitted' => [
                'subject' => ':brand enviou o questionário inicial',
                'body' => 'As pessoas da :brand enviaram o seu questionário. Abra as respostas para o ler.',
            ],
            'changed' => [
                'subject' => ':brand alterou as suas respostas',
                'body' => 'As pessoas da :brand alteraram as suas respostas depois de enviarem. Abra as respostas para ver as alterações.',
            ],
            'comment' => [
                'subject' => 'A :brand comentou o questionário',
                'body' => 'Alguém da :brand escreveu um comentário no questionário. Abra as respostas para o ler.',
            ],
        ],
    ],
    // PL-6X.2: the colleague invitation, the first step and the "file requested" mail. Machine-written translation.
    'file_request' => [
        'subject' => ':brand: é necessário um ficheiro',
        'body' => 'A sua agência pediu um ficheiro para :brand. Abra o portal para ver o que é necessário e carregue-o.',
    ],
];
