<?php

declare(strict_types=1);

// PL-5.1 S10: the agency e-mail "your client has been active on a wave". Never carries text a client wrote.
return [
    'subject' => 'Νέα δραστηριότητα από το :brand στο :wave',
    'greeting' => 'Γεια σου :name,',
    'body' => 'Τα άτομα του :brand απάντησαν ή σχολίασαν στο κύμα «:wave». Άνοιξέ το για να δεις τι είναι νέο.',
    'cta' => 'Άνοιγμα του κύματος',
    'footer' => 'Λαμβάνεις το πολύ ένα τέτοιο email κάθε 30 λεπτά για κάθε κύμα. Μπορείς να το απενεργοποιήσεις στις ρυθμίσεις ειδοποιήσεων.',
];
