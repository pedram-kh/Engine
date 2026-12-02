<?php

declare(strict_types=1);

return [
    'system' => [
        'assignment' => [
            'contracted' => 'Il-kuntratt ġie ffirmat — il-produzzjoni tista\' tibda.',
            'contracted_without_contract' => 'Il-produzzjoni tista\' tibda.',
            'contracted_as_candidate' => 'Aċċettat bħala kandidat, soġġett għall-approvazzjoni tal-marka.',
            'draft_submitted' => 'L-abbozz ġie mibgħut għar-reviżjoni.',
            'draft_approved' => 'L-abbozz ġie approvat.',
            'revision_requested' => 'Intalbu reviżjonijiet tal-abbozz.',
            'draft_rejected' => 'L-abbozz ġie rrifjutat.',
            'posted_by_creator' => 'Il-kreatur immarka l-kontenut bħala ppubblikat.',
            'live_verified' => 'Il-post live ġie vverifikat.',
            'manually_verified' => 'Il-post ġie vverifikat manwalment.',
            'resubmit_requested' => 'Intalab li jerġa\' jintbagħat.',
            'payment_released' => 'Il-ħlas ġie rilaxxat.',
        ],
    ],
    'digest' => [
        'subject' => 'Għandek messaġġi mhux maqruta',
        'greeting' => 'Bonġu, :name,',
        'intro' => 'Għandek :count messaġġ/i mhux maqrut/a f\' :threads konversazzjoni/jiet.',
        'cta' => 'Iftaħ il-messaġġi',
        'thread_line' => ':campaign ma\' :counterparty — :count mhux maqrut/a',
        'unknown_campaign' => 'kampanja',
        'unknown_counterparty' => 'xi ħadd',
    ],

    'new_message' => [
        'subject_campaign' => 'Messaġġ ġdid dwar :counterparty',
        'subject_relationship' => 'Messaġġ ġdid mingħand :counterparty',
        'greeting' => 'Bonġu, :name,',
        'body_campaign' => ':sender bagħtlek messaġġ ġdid dwar ":counterparty".',
        'body_relationship' => ':sender minn :counterparty bagħtlek messaġġ ġdid.',
        'cta' => 'Iftaħ il-konversazzjoni',
    ],

    // PL-6.1 (P2): the agency may not write to a creator who has not been told yet.
    'creator_not_revealed' => 'Dan il-kreatur għadu ma ġiex infurmat. Se jisma\' minnek meta jintbagħat il-brief jew meta tgħidlu li ma ntgħażilx.',
];
