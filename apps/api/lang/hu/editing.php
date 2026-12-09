<?php

declare(strict_types=1);

// PL-7.1: the first mail of video editing ("a job was assigned to you"). No brand, creator or script name, no note, no date.
// Machine-written translation (PL-7.1), not reviewed by a native speaker.
return [
    'greeting' => 'Szia, :name!',
    'job_assigned' => [
        'subject' => 'Új vágási feladat neked',
        'body' => 'Vágási feladatot kaptál. Nyisd meg, hogy lásd a forgatókönyvet, a jóváhagyott felvételeket és az előírásokat.',
    ],
    'cta' => 'Feladat megnyitása',
    // Machine-written translation (PL-7.3), not reviewed by a native speaker.
    // PL-7.3: the mail to the editor when a reviewer asks for changes (once per round). No brand, creator, comment or note text.
    'changes_requested' => [
        'subject' => 'Módosításokat kértek a vágási feladatodon',
        'body' => 'Az ügynökség megnézte a vágásodat, és módosításokat kért. Nyisd meg a javításokat, hogy lásd, mit kell javítani, majd tölts fel új verziókat és küldd be újra.',
        'cta' => 'Javítások megnyitása',
    ],
];
