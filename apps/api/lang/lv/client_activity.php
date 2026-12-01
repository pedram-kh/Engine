<?php

declare(strict_types=1);

// PL-5.1 S10: the agency e-mail "your client has been active on a wave". Never carries text a client wrote.
return [
    'subject' => 'Jauna :brand aktivitāte vilnī :wave',
    'greeting' => 'Sveiki, :name,',
    'body' => 'Cilvēki no :brand atbildēja vilnim “:wave” vai to komentēja. Atveriet to, lai redzētu, kas jauns.',
    'cta' => 'Atvērt vilni',
    'footer' => 'Jūs saņemsiet ne vairāk kā vienu šādu e-pastu ik pēc 30 minūtēm par katru vilni. Varat tos izslēgt paziņojumu iestatījumos.',
];
