<?php

declare(strict_types=1);

// AH-102 — mobile push copy for the creator app (14 eligible notification types).
//
// Keyed by the notification type's dotted value with `.` → `_`. Each type has a
// fixed `title` and an optional `body`. Privacy contract (Q6): NO message text,
// feedback, or rejection reason ever appears here or can reach a payload — the
// only dynamic parts are the allowlisted NAME placeholders (:campaign_name,
// :agency_name, :counterparty_name, :sender_name), injected untranslated and
// placed after a colon/dash/parenthesis so no inflection of a name is needed.
// If a body's name is missing at send time the body is dropped and the title
// alone is sent.
return [
    'assignment_invited' => [
        'title' => 'Νέα πρόσκληση σε καμπάνια',
        'body' => 'Λάβατε πρόσκληση: :campaign_name',
    ],
    'assignment_invited_candidate' => [
        'title' => 'Πρόσκληση ως υποψήφιος',
        'body' => 'Με την επιφύλαξη της έγκρισης της επωνυμίας: :campaign_name',
    ],
    'assignment_not_selected' => [
        'title' => 'Ενημέρωση καμπάνιας',
        'body' => 'Δεν επιλεγήκατε για αυτή την καμπάνια: :campaign_name',
    ],
    'assignment_revision_requested' => [
        'title' => 'Ζητήθηκαν αναθεωρήσεις',
        'body' => 'Ζητήθηκαν αλλαγές στο προσχέδιό σας: :campaign_name',
    ],
    'assignment_draft_approved' => [
        'title' => 'Το προσχέδιο εγκρίθηκε',
        'body' => 'Το προσχέδιό σας εγκρίθηκε: :campaign_name',
    ],
    'assignment_draft_rejected' => [
        'title' => 'Το προσχέδιο απορρίφθηκε',
        'body' => 'Το προσχέδιό σας απορρίφθηκε: :campaign_name',
    ],
    'assignment_completed_on_approval' => [
        'title' => 'Η καμπάνια ολοκληρώθηκε',
        'body' => 'Ολοκληρώθηκε: :campaign_name',
    ],
    'assignment_offer_edited' => [
        'title' => 'Η προσφορά ενημερώθηκε',
        'body' => 'Η προσφορά για :campaign_name ενημερώθηκε',
    ],
    'assignment_manually_verified' => [
        'title' => 'Η ανάρτηση επαληθεύτηκε',
        'body' => 'Η ανάρτησή σας επαληθεύτηκε: :campaign_name',
    ],
    'message_received_by_creator' => [
        'title' => 'Νέο μήνυμα',
        'body' => 'Από :sender_name — :campaign_name',
    ],
    'message_relationship_received_by_creator' => [
        'title' => 'Νέο μήνυμα',
        'body' => 'Από :sender_name (:agency_name)',
    ],
    'campaign_application_accepted' => [
        'title' => 'Η αίτηση έγινε δεκτή',
        'body' => 'Έγινε δεκτή από :agency_name — :campaign_name',
    ],
    'campaign_job_posted' => [
        'title' => 'Νέα διαθέσιμη καμπάνια',
        'body' => 'Νέο από :agency_name: :campaign_name',
    ],
    'creator_approved' => [
        'title' => 'Εγκριθήκατε',
        'body' => 'Ο λογαριασμός δημιουργού σας εγκρίθηκε. Ανοίξτε την εφαρμογή για να ξεκινήσετε.',
    ],
    'creator_rejected' => [
        'title' => 'Ενημέρωση για την αίτησή σας',
        'body' => 'Ανοίξτε την εφαρμογή για λεπτομέρειες.',
    ],
    'agency_creator_relation_admin_connected' => [
        'title' => 'Συνδεθήκατε με πρακτορείο',
        'body' => 'Η σύνδεση ολοκληρώθηκε: :agency_name',
    ],
    'agency_creator_relation_disconnected' => [
        'title' => 'Η σύνδεση με το πρακτορείο έληξε',
        'body' => 'Η σύνδεση έληξε: :counterparty_name',
    ],
    'handoff_brief_sent' => [
        'title' => 'Το briefing σας είναι έτοιμο',
        'body' => 'Ανοίξτε το briefing: :campaign_name',
    ],
    'handoff_brief_updated' => [
        'title' => 'Το briefing σας ενημερώθηκε',
        'body' => 'Ρίξτε μια ματιά: :campaign_name',
    ],
    'handoff_reminder_sent' => [
        'title' => 'Υπενθύμιση',
        'body' => 'Ανοίξτε το briefing: :campaign_name',
    ],
    'handoff_reminder_sent_ack' => [
        'title' => 'Επιβεβαιώστε το briefing μέχρι αύριο',
        'body' => 'Ανοίξτε το briefing: :campaign_name',
    ],
    'handoff_reminder_sent_film' => [
        'title' => 'Το γύρισμα λήγει αύριο',
        'body' => 'Ανοίξτε το briefing: :campaign_name',
    ],
    'handoff_reminder_sent_upload' => [
        'title' => 'Η μεταφόρτωση λήγει αύριο',
        'body' => 'Ανοίξτε το briefing: :campaign_name',
    ],
    'handoff_ack_overdue' => [
        'title' => 'Παρακαλούμε επιβεβαιώστε το briefing',
        'body' => 'Η ημερομηνία έχει περάσει: :campaign_name',
    ],
    'handoff_footage_creator' => [
        'title' => 'Το υλικό σας',
        'body' => 'Ανοίξτε το briefing: :campaign_name',
    ],
    'handoff_footage_creator_refilm' => [
        'title' => 'Παρακαλούμε ξαναγυρίστε ένα κλιπ',
        'body' => 'Ανοίξτε το briefing: :campaign_name',
    ],
    'handoff_footage_creator_approved' => [
        'title' => 'Το υλικό σας εγκρίθηκε',
        'body' => 'Ευχαριστούμε: :campaign_name',
    ],
    'handoff_footage_creator_film_passed' => [
        'title' => 'Η προθεσμία γυρίσματος πέρασε',
        'body' => 'Ανοίξτε το briefing: :campaign_name',
    ],
    'handoff_footage_creator_upload_passed' => [
        'title' => 'Η προθεσμία μεταφόρτωσης πέρασε',
        'body' => 'Ανοίξτε το briefing: :campaign_name',
    ],
];
