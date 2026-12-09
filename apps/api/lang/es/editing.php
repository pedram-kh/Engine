<?php

declare(strict_types=1);

// PL-7.1: the first mail of video editing ("a job was assigned to you"). No brand, creator or script name, no note, no date.
// Machine-written translation (PL-7.1), not reviewed by a native speaker.
return [
    'greeting' => 'Hola, :name:',
    'job_assigned' => [
        'subject' => 'Un nuevo trabajo de edición para ti',
        'body' => 'Se te ha asignado un trabajo de edición. Ábrelo para ver el guion, el material aprobado y las especificaciones.',
    ],
    'cta' => 'Abrir el trabajo',
    // Machine-written translation (PL-7.3), not reviewed by a native speaker.
    // PL-7.3: the mail to the editor when a reviewer asks for changes (once per round). No brand, creator, comment or note text.
    'changes_requested' => [
        'subject' => 'Se han pedido cambios en tu trabajo de edición',
        'body' => 'La agencia ha visto tu montaje y ha pedido cambios. Abre las revisiones para ver qué corregir, luego sube nuevas versiones y vuelve a enviar.',
        'cta' => 'Abrir las revisiones',
    ],
];
