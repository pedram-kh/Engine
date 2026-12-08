<?php

declare(strict_types=1);

/*
 * Loaded before the three whole-suite Pest runs (`-d auto_prepend_file=`): the PostgreSQL run (`composer test:pg`, PL-7.1 addendum),
 * and, since the PL-7.2 addendum of 2026-12-08, the hermetic run in `.github/workflows/ci.yml` and the SQLite run (`composer test`).
 * When the process ends, normally or on a fatal error, it prints the peak memory and the limit, so the headroom of each run is known.
 * It prints a number only; it reads and changes nothing else.
 */
register_shutdown_function(static function (): void {
    fwrite(STDERR, sprintf("\n[peak-memory] %.1f MB peak of memory_limit %s\n", memory_get_peak_usage(true) / 1048576, (string) ini_get('memory_limit')));
});
