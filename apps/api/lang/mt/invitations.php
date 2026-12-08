<?php

declare(strict_types=1);

return [
    'email' => [
        'subject' => 'Ġejt mistieden/a tingħaqad ma\' :agency fuq :app',
        'greeting' => 'Bonġu, :name,',
        'body' => ':inviter stiednek/et tingħaqad ma\' :agency bħala :role. Din l-istedina tiskadi f\'  :days jum.',
        'cta' => 'Aċċetta l-istedina',
        'ignore' => 'Jekk ma kuntx qed tistenna din l-istedina, tista\' tinjora din l-email b\'mod sigur.',
    ],
    'roles' => [
        'agency_admin' => 'Amministratur',
        'agency_manager' => 'Maniġer',
        'agency_staff' => 'Membru tal-istaff',
        'agency_editor' => 'Editur',
    ],
];
