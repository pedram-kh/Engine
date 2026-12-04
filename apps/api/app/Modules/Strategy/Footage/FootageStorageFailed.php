<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Footage;

use RuntimeException;

/** PL-6.3: the object store could not be reached or refused a call. The message never holds a key or a link. */
final class FootageStorageFailed extends RuntimeException {}
