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
    /**
     * A migration whose down() cannot run on SQLite, with the reason. Its up() still runs in the round trip on SQLite, and its down()
     * runs on PostgreSQL. Only a migration that may not be edited belongs here.
     *
     * @var array<string, string>
     */
    public const SQLITE_NO_DOWN = [
        // PL-7.3 (pushed, not deployed): drops its foreign key by name, which SQLite cannot do. Editing a pushed migration needs a ruling;
        // R.5.8 (2026-12-10) allowed it for the PL-8 Part 1 migrations only. Rolling back `create_editing_comments_table` drops the
        // column with the table, and this migration's up() puts it back, so the schema after the round trip is complete on SQLite too.
        '2026_12_09_100403_add_parent_id_to_editing_comments_table' => 'drops a foreign key by name (PL-7.3; not edited without a ruling)',
    ];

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
