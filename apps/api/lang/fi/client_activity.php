<?php

declare(strict_types=1);

// PL-5.1 S10: the agency e-mail "your client has been active on a wave". Never carries text a client wrote.
return [
    'subject' => 'Uutta toimintaa: :brand, :wave',
    'greeting' => 'Hei :name,',
    'body' => 'Henkilöt yrityksestä :brand vastasivat aaltoon ":wave" tai kommentoivat sitä. Avaa se nähdäksesi, mikä on uutta.',
    'cta' => 'Avaa aalto',
    'footer' => 'Saat enintään yhden tällaisen sähköpostin 30 minuutin välein aaltoa kohden. Voit kytkeä ne pois ilmoitusasetuksista.',
];
