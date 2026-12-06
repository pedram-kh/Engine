<?php

declare(strict_types=1);

return [
    'invitation' => [
        'subject' => 'Nyní můžete vidět :brand na Catalystu',
        'greeting' => 'Dobrý den,',
        'body' => ':agency vám zpřístupnila portál značky :brand na Catalystu. Zde s vámi sdílí svou práci.',
        'cta' => 'Otevřít portál',
        'how' => 'Pro přihlášení otevřete portál a zadejte tuto e-mailovou adresu. Pokaždé vám pošleme kód.',
        'ignore' => 'Pokud jste tento e-mail neočekávali, ignorujte jej. Nic se nestane, dokud portál neotevřete a nepřihlásíte se.',
    ],
    'code' => [
        'subject' => 'Váš přihlašovací kód pro :brand',
        'intro' => 'Váš kód je:',
        'expiry' => 'Platí :minutes minut a pouze jednou. Pokud jste o něj nežádali, ignorujte tento e-mail: bez kódu se nikdo nepřihlásí.',
    ],
    'work_ready' => [
        'subject' => 'Na Catalystu na vás čeká nová práce pro :brand',
        'body' => ':agency sdílí novou práci pro :brand na Catalystu. Otevřete portál a podívejte se.',
    ],
    // PL-6X.1: the questionnaire invitation and the agency's activity mail. Machine-written translation.
    'questionnaire' => [
        'invite' => [
            'subject' => 'Vyplňte prosím dotazník pro :brand',
            'body' => ':agency připravila v Catalyst krátký dotazník pro :brand, aby vás a váš produkt lépe poznala.',
            'step' => 'Dotazník je první krok. Můžete odpovídat postupně: odpovědi se průběžně ukládají.',
        ],
        'activity' => [
            'greeting' => 'Dobrý den, :name,',
            'cta' => 'Otevřít odpovědi',
            'footer' => 'Tento e-mail dostáváte kvůli svému nastavení oznámení v Catalyst.',
            'submitted' => [
                'subject' => ':brand odeslal(a) úvodní dotazník',
                'body' => 'Lidé z :brand odeslali svůj dotazník. Otevřete odpovědi a přečtěte si je.',
            ],
            'changed' => [
                'subject' => ':brand změnil(a) odpovědi v úvodním dotazníku',
                'body' => 'Lidé z :brand změnili své odpovědi po odeslání. Otevřete odpovědi a prohlédněte si změny.',
            ],
            'comment' => [
                'subject' => ':brand okomentoval dotazník',
                'body' => 'Někdo z :brand napsal komentář k dotazníku. Otevřete odpovědi a přečtěte si ho.',
            ],
        ],
    ],
];
