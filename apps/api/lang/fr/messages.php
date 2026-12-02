<?php

declare(strict_types=1);

return [
    'system' => [
        'assignment' => [
            'contracted' => 'Le contrat a été signé — la production peut commencer.',
            'contracted_without_contract' => 'La production peut commencer.',
            'contracted_as_candidate' => 'Accepté(e) comme candidat(e), sous réserve de l\'approbation de la marque.',
            'draft_submitted' => 'Un brouillon a été soumis pour révision.',
            'draft_approved' => 'Le brouillon a été approuvé.',
            'revision_requested' => 'Des modifications ont été demandées sur le brouillon.',
            'draft_rejected' => 'Le brouillon a été rejeté.',
            'posted_by_creator' => 'Le créateur a marqué le contenu comme publié.',
            'live_verified' => 'La publication en ligne a été vérifiée.',
            'manually_verified' => 'La publication a été vérifiée manuellement.',
            'resubmit_requested' => 'Une nouvelle soumission a été demandée.',
            'payment_released' => 'Le paiement a été versé.',
        ],
    ],

    'digest' => [
        'subject' => 'Vous avez des messages non lus',
        'greeting' => 'Bonjour :name,',
        'intro' => 'Vous avez :count message(s) non lu(s) dans :threads conversation(s).',
        'cta' => 'Ouvrir vos messages',
        'thread_line' => ':campaign avec :counterparty — :count non lu(s)',
        'unknown_campaign' => 'une campagne',
        'unknown_counterparty' => 'quelqu\'un',
    ],

    'new_message' => [
        'subject_campaign' => 'Nouveau message concernant :counterparty',
        'subject_relationship' => 'Nouveau message de :counterparty',
        'greeting' => 'Bonjour :name,',
        'body_campaign' => ':sender vous a envoyé un nouveau message concernant ":counterparty".',
        'body_relationship' => ':sender de :counterparty vous a envoyé un nouveau message.',
        'cta' => 'Ouvrir la conversation',
    ],

    // PL-6.1 (P2): the agency may not write to a creator who has not been told yet.
    'creator_not_revealed' => 'Ce créateur n\'a pas encore été prévenu. Il aura de vos nouvelles à l\'envoi du brief ou lorsque vous lui direz qu\'il n\'a pas été retenu.',
];
