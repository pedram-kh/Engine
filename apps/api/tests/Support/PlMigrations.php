<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * The ONE list of Production Line migrations: `tests/Support/pl_migrations.txt` (the rehearsal's list, file names in run order).
 *
 * Ruling R.5.11 (2026-12-10): every sprint's migrations are in the round-trip list. The schema round trip (`StrategySchemaTest` P1)
 * reads its migrations from here, and `PlMigrationListTest` fails when a migration file from the first PL migration on is missing
 * from the list (or the list names a file that does not exist), so a new sprint cannot forget it again (CI run 48444402653).
 */
final class PlMigrations
{
    // Ruling R.5.12 (2026-12-10): no PL migration skips its down() on SQLite any more. The one that did
    // (`2026_12_09_100403_add_parent_id_to_editing_comments_table`) now drops its foreign key by column there (down() only, as R.5.8);
    // `PlMigrationListTest` fails if the round trip skips a migration again.

    public static function listFile(): string
    {
        return __DIR__.'/pl_migrations.txt';
    }

    /**
     * @return list<string> the PL migration names, without `.php`, in run order
     */
    public static function names(): array
    {
        $lines = file(self::listFile(), FILE_IGNORE_NEW_LINES) ?: [];

        return array_values(array_map(
            static fn (string $line): string => preg_replace('/\.php$/', '', trim($line)) ?? '',
            array_filter($lines, static fn (string $line): bool => trim($line) !== ''),
        ));
    }

    /**
     * @return list<string> every migration file name (without `.php`) from the first PL migration on, sorted as Laravel runs them
     */
    public static function filesFromFirst(): array
    {
        $names = self::names();
        $first = $names[0] ?? '';
        $files = array_map(static fn (string $path): string => basename($path, '.php'), glob(database_path('migrations').'/*.php') ?: []);
        sort($files);

        return array_values(array_filter($files, static fn (string $file): bool => strcmp($file, $first) >= 0));
    }
}
