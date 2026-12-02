<?php

declare(strict_types=1);

return [
    'system' => [
        'assignment' => [
            'contracted' => 'Síníodh an conradh — is féidir léiriú tosú.',
            'contracted_without_contract' => 'Is féidir léiriú tosú.',
            'contracted_as_candidate' => 'Glacadh leat mar iarrthóir, faoi réir cheadú an bhranda.',
            'draft_submitted' => 'Cuireadh an dréacht isteach le hathbhreithniú.',
            'draft_approved' => 'Ceadaíodh an dréacht.',
            'revision_requested' => 'Iarradh athbhreithnithe dréachta.',
            'draft_rejected' => 'Diúltaíodh don dréacht.',
            'posted_by_creator' => 'Mharcáil an cruthaitheoir an t-ábhar mar postáilte.',
            'live_verified' => 'Fíoraíodh an postáil bheo.',
            'manually_verified' => 'Fíoraíodh an postáil de láimh.',
            'resubmit_requested' => 'Iarradh athchur isteach.',
            'payment_released' => 'Scaoileadh an íocaíocht.',
        ],
    ],
    'digest' => [
        'subject' => 'Tá teachtaireachtaí gan léamh agat',
        'greeting' => 'Dia duit, :name,',
        'intro' => 'Tá :count teachtaireacht/aí gan léamh agat i :threads comhrá/comhráite.',
        'cta' => 'Oscail teachtaireachtaí',
        'thread_line' => ':campaign le :counterparty — :count gan léamh',
        'unknown_campaign' => 'feachtas',
        'unknown_counterparty' => 'duine éigin',
    ],

    'new_message' => [
        'subject_campaign' => 'Teachtaireacht nua faoi :counterparty',
        'subject_relationship' => 'Teachtaireacht nua ó :counterparty',
        'greeting' => 'Dia duit, :name,',
        'body_campaign' => 'Sheol :sender teachtaireacht nua chugat faoi ":counterparty".',
        'body_relationship' => 'Sheol :sender ó :counterparty teachtaireacht nua chugat.',
        'cta' => 'Oscail an comhrá',
    ],

    // PL-6.1 (P2): the agency may not write to a creator who has not been told yet.
    'creator_not_revealed' => 'Níor cuireadh in iúl don chruthaitheoir seo go fóill. Cloisfidh sé uait nuair a sheolfar an giolcadh nó nuair a insíonn tú dó nár roghnaíodh é.',
];
