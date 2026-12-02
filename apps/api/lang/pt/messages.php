<?php

declare(strict_types=1);

return [
    'system' => [
        'assignment' => [
            'contracted' => 'O contrato foi assinado — a produção pode começar.',
            'contracted_without_contract' => 'A produção pode começar.',
            'contracted_as_candidate' => 'Aceite como candidato/a, sujeito à aprovação da marca.',
            'draft_submitted' => 'Um rascunho foi enviado para revisão.',
            'draft_approved' => 'O rascunho foi aprovado.',
            'revision_requested' => 'Foram solicitadas revisões no rascunho.',
            'draft_rejected' => 'O rascunho foi rejeitado.',
            'posted_by_creator' => 'O criador marcou o conteúdo como publicado.',
            'live_verified' => 'A publicação ao vivo foi verificada.',
            'manually_verified' => 'A publicação foi verificada manualmente.',
            'resubmit_requested' => 'Foi solicitado um reenvio.',
            'payment_released' => 'O pagamento foi liberado.',
        ],
    ],

    'digest' => [
        'subject' => 'Você tem mensagens não lidas',
        'greeting' => 'Olá :name,',
        'intro' => 'Você tem :count mensagem(ns) não lida(s) em :threads conversa(s).',
        'cta' => 'Abrir as suas mensagens',
        'thread_line' => ':campaign com :counterparty — :count não lidas',
        'unknown_campaign' => 'uma campanha',
        'unknown_counterparty' => 'alguém',
    ],

    'new_message' => [
        'subject_campaign' => 'Nova mensagem sobre :counterparty',
        'subject_relationship' => 'Nova mensagem de :counterparty',
        'greeting' => 'Olá :name,',
        'body_campaign' => ':sender enviou-lhe uma nova mensagem sobre ":counterparty".',
        'body_relationship' => ':sender de :counterparty enviou-lhe uma nova mensagem.',
        'cta' => 'Abrir a conversa',
    ],

    // PL-6.1 (P2): the agency may not write to a creator who has not been told yet.
    'creator_not_revealed' => 'Este criador ainda não foi informado. Ele saberá de si quando o briefing for enviado ou quando lhe disser que não foi selecionado.',
];
