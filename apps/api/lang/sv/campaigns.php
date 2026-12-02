<?php

declare(strict_types=1);

return [
    'assignment_notifications' => [
        // The draft-round clause shared by both review-cycle mails (AH-068).
        'round' => 'Utkast :n',
        'round_subject' => ':subject (:round)',
        'draft_submitted' => [
            'email' => [
                'subject' => ':creator skickade in ett utkast för granskning',
                'greeting' => 'Hej :name,',
                'body' => ':creator har skickat in ett utkast för ":campaign". Öppna kampanjen för att godkänna det, begära ändringar eller avvisa det.',
                'cta' => 'Granska utkastet',
            ],
        ],
        'reviewed' => [
            'email' => [
                'subject_approved' => 'Ditt utkast för :campaign godkändes',
                'subject_revision_requested' => 'Ändringar begärda för ditt :campaign-utkast',
                'subject_rejected' => 'En uppdatering om ditt :campaign-utkast',
                'greeting' => 'Hej :name,',
                'body_approved' => 'Bra nyheter — ditt utkast för ":campaign" godkändes. Du kan nu publicera det och skicka in den live-länken.',
                'body_revision_requested' => 'Byrån har begärt ändringar för ditt utkast till ":campaign". Granska feedbacken nedan och skicka in på nytt.',
                'body_rejected' => 'Efter granskning accepterades inte ditt utkast för ":campaign" och uppdraget har avslutats.',
                'feedback_label' => 'Feedback',
                'cta' => 'Visa uppdraget',
            ],
        ],
        'verification_failed' => [
            'email' => [
                'subject' => 'Kunde inte verifiera inlägget för :campaign',
                'greeting' => 'Hej :name,',
                'body' => 'Vi kunde inte automatiskt verifiera :creator\'s inlägg för ":campaign". Granska den inskickade länken.',
                'reason_label' => 'Vad hände',
                'reason_not_found' => 'Inlägget kunde inte hittas på den inskickade länken.',
                'reason_mismatch' => 'Inlägget på den inskickade länken verkar inte tillhöra creatorns anslutna konto.',
                'cta' => 'Granska uppdraget',
            ],
        ],
        'completed_on_approval' => [
            'email' => [
                'subject' => 'Ditt arbete för :campaign är klart',
                'greeting' => 'Hej :name,',
                'body' => 'Ditt utkast för ":campaign" har godkänts. I den här kampanjen publicerar byrån innehållet, så ditt uppdrag är nu klart — du behöver inte göra något mer.',
                'cta' => 'Visa uppdraget',
            ],
        ],
        'offer_edited' => [
            'email' => [
                'subject' => 'Erbjudandet för :campaign har uppdaterats',
                'greeting' => 'Hej :name,',
                'body' => 'Byrån har uppdaterat erbjudandet för ”:campaign”. Beloppet har ändrats från :previous till :new.',
                'cta' => 'Visa erbjudandet',
            ],
        ],
        'manually_verified' => [
            'email' => [
                'subject' => 'Ditt inlägg för :campaign accepterades',
                'greeting' => 'Hej :name,',
                'body' => 'Bra nyheter — byrån har granskat och accepterat ditt inlägg för ":campaign". Ingen ytterligare åtgärd krävs.',
                'cta' => 'Visa uppdraget',
            ],
        ],
        'post_verified' => [
            'email' => [
                'subject' => 'Ditt inlägg för :campaign har verifierats',
                'greeting' => 'Hej :name,',
                'body' => 'Goda nyheter — ditt inlägg för ":campaign" hittades på länken du skickade in och har verifierats. Ingen ytterligare åtgärd krävs.',
                'cta' => 'Visa uppdraget',
            ],
        ],
        'resubmit_requested' => [
            'email' => [
                'subject' => 'Åtgärd krävs för ditt :campaign-inlägg',
                'greeting' => 'Hej :name,',
                'body_fresh' => 'Byrån kunde inte verifiera ditt inlägg för ":campaign" och ber dig skicka in en ny inläggslänk. Öppna uppdraget för att skicka in igen.',
                'body_in_place' => 'Byrån kunde inte verifiera ditt inlägg för ":campaign" och ber dig rätta den inskickade länken. Öppna uppdraget för att uppdatera den.',
                'feedback_label' => 'Notering från byrån',
                'cta' => 'Öppna uppdraget',
            ],
        ],
        'contract_attached' => [
            'email' => [
                'subject' => 'Kontrakt klart för :campaign',
                'greeting' => 'Hej :name,',
                'body' => 'Ett kontrakt för ":campaign" är klart för din granskning. Öppna uppdraget för att läsa villkoren och acceptera.',
                'cta' => 'Granska kontraktet',
            ],
        ],
        'contract_accepted' => [
            'email' => [
                'subject' => ':creator accepterade kontraktet',
                'greeting' => 'Hej :name,',
                'body' => ':creator har accepterat kontraktet för ":campaign". De kan nu börja arbeta med sitt utkast.',
                'cta' => 'Visa kampanjen',
            ],
        ],
        'not_selected' => [
            'email' => [
                'subject' => 'Ett besked om :campaign',
                'body' => 'Det finns ett besked om ":campaign". Du valdes inte för den här kampanjen. Öppna appen för att se det.',
                'cta' => 'Se beskedet',
            ],
        ],
        'invite_received' => [
            'email' => [
                'subject_fresh' => 'Du har ett nytt erbjudande för :campaign',
                'subject_re_offer' => 'Uppdaterat erbjudande för :campaign',
                'greeting' => 'Hej :name,',
                'body_fresh' => 'Du har blivit inbjuden att arbeta med ":campaign". Öppna uppdraget för att granska erbjudandet och svara.',
                'body_re_offer' => 'Ett uppdaterat erbjudande väntar på dig för ":campaign". Öppna uppdraget för att granska det och svara.',
                'cta' => 'Visa erbjudandet',
                'subject_candidate' => 'Du är inbjuden som kandidat till :campaign',
                'body_candidate' => 'Du har blivit inbjuden som kandidat till ”:campaign”. Du är kandidat, med förbehåll för varumärkets godkännande. Öppna inbjudan för att se detaljerna och svara.',
                'subject_re_offer_candidate' => 'En ändring i din inbjudan till :campaign',
                'body_re_offer_candidate' => 'Detaljerna i din inbjudan som kandidat till ”:campaign” har ändrats. Du är fortfarande kandidat, med förbehåll för varumärkets godkännande. Öppna inbjudan för att se dem.',
                'cta_candidate' => 'Visa inbjudan',
            ],
        ],
    ],
    // AH-056 (Jobs Board chunk 3, D6) — the job-posted fan-out mail. Queued and
    // localized at queue time to the recipient's preferred_language, rendered
    // through the shared `catalyst` markdown theme. Carries the agency + campaign
    // names and a deep link only: the brand's identity is board content, behind
    // the visibility predicate, and an inbox is not.
    'job_posted' => [
        'subject' => ':agency har publicerat ett nytt jobb',
        'greeting' => 'Hej :name,',
        'body' => ':agency har publicerat ett nytt jobb på din tavla: ":campaign". Öppna det för att se detaljerna och ansöka.',
        'cta' => 'Visa jobbet',
        'ignore' => 'Du får det här meddelandet eftersom du finns på kreatörslistan hos :agency.',
    ],
    // AH-058 (Jobs Board chunk 4, D6) — the three application mails. All three
    // are queued and localized at queue time to the recipient's
    // preferred_language (a worker has no request locale), and all three are
    // gated by the `application_notifications_enabled` Pennant flag on the MAIL
    // leg only — the in-app rows write regardless.
    //
    // `rejected` carries TWO body variants selected by
    // ApplicationRejectionCause (`body_agency_rejected` / `body_campaign_closed`)
    // under ONE subject, the draft-reviewed `body_ . $outcome` precedent: the
    // recipient's question is the same either way, and two mailables would double
    // 24 locales of copy to express one sentence of difference.
    //
    // ⚠ No agency-supplied reason exists anywhere in the reject copy, by design
    // (D4): none is collected or stored, and the audit row plus its actor is the
    // internal record.
    'campaign_application' => [
        'submitted' => [
            'subject' => 'Ny ansökan till :campaign',
            'greeting' => 'Hej :name,',
            'body' => ':creator har sökt ”:campaign”. Öppna kampanjen för att granska ansökan och skicka ett erbjudande.',
            'cta' => 'Granska ansökan',
        ],
        'accepted' => [
            'subject' => 'Din ansökan till :campaign har accepterats',
            'greeting' => 'Hej :name,',
            'body' => ':agency har accepterat din ansökan till ”:campaign” och skickat dig ett erbjudande. Öppna uppdraget för att läsa villkoren och tacka ja eller nej.',
            'cta' => 'Visa erbjudandet',
        ],
        'rejected' => [
            'subject' => 'Nytt om din ansökan till :campaign',
            'greeting' => 'Hej :name,',
            'body_agency_rejected' => 'Tack för din ansökan till ”:campaign”. Du blev inte vald till det här jobbet. Nya jobb publiceras löpande på din tavla.',
            'body_campaign_closed' => 'Tack för din ansökan till ”:campaign”. Kampanjen är avslutad, så din ansökan går inte vidare. Nya jobb publiceras löpande på din tavla.',
            'cta' => 'Visa jobbannonser',
        ],
    ],
    // AH-069 (D6/Q4) — the refuse-flip message. Turning posting OFF stops the
    // board RENDERING its posting column, so a card sitting there would be
    // present in the database and invisible on screen. The update endpoint
    // refuses the flip and says which cards are in the way, by creator name; the
    // machine-readable count and the assignment/card ULIDs travel in the error's
    // `meta` so a client can link straight to them.
    'posting_toggle' => [
        'cards_present' => '{1} :creators har fortfarande ett kort i publiceringskolumnen. Flytta kortet ur kolumnen innan du stänger av publicering av kreatörer.|[2,*] :count kort finns fortfarande i publiceringskolumnen (:creators). Flytta dem ur kolumnen innan du stänger av publicering av kreatörer.',
    ],
];
