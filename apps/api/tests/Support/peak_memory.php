<?php

declare(strict_types=1);

/*
 * Loaded before the PostgreSQL Pest run (`composer test:pg`, `-d auto_prepend_file=`). When the process ends, normally or on a fatal
 * error, it prints the peak memory and the limit, so the headroom of the whole-suite run is known (PL-7.1 addendum, 2026-12-08).
 * It prints a number only; it reads and changes nothing else.
 */
register_shutdown_function(static function (): void {
    fwrite(STDERR, sprintf("\n[peak-memory] %.1f MB peak of memory_limit %s\n", memory_get_peak_usage(true) / 1048576, (string) ini_get('memory_limit')));
});
