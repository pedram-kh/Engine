<?php

declare(strict_types=1);

// PL-5.1 S10: the agency e-mail "your client has been active on a wave". Never carries text a client wrote.
return [
    'subject' => 'Нова активност от :brand във :wave',
    'greeting' => 'Здравей, :name,',
    'body' => 'Хората от :brand отговориха или коментираха вълната „:wave“. Отвори я, за да видиш какво е ново.',
    'cta' => 'Отвори вълната',
    'footer' => 'Получаваш най-много един такъв имейл на всеки 30 минути за всяка вълна. Можеш да ги изключиш в настройките за известия.',
];
