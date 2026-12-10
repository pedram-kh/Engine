<?php

declare(strict_types=1);

use Tests\Support\PlMigrations;
use Tests\TestCase;

uses(TestCase::class);

/*
 * Ruling R.5.11 (2026-12-10): every sprint's migrations are in the round-trip list. The list is `tests/Support/pl_migrations.txt`
 * (the rehearsal's list); the schema round trip (`StrategySchemaTest` P1) reads it through `PlMigrations::names()`. This test fails when
 * a migration file from the first PL migration on is missing from the list, when the list names a file that does not exist, and when
 * the round trip stops reading the list. Before 2026-12-10 the round trip had its own hand-written list and PL-8 Part 1 forgot it
 * (CI run 48444402653); PL-7.3 once forgot the rehearsal list (pl-8-1-review item 10).
 */

it('R.5.11: every migration file from the first PL migration on is in the one PL list, and the list names only real files, in run order', function (): void {
    $list = PlMigrations::names();
    $files = PlMigrations::filesFromFirst();

    expect($list[0] ?? null)->toBe('2026_11_17_100000_create_waves_table');
    // One message per missing file, so the red line names it.
    expect(array_values(array_diff($files, $list)))->toBe([], 'migration files missing from tests/Support/pl_migrations.txt');
    expect(array_values(array_diff($list, $files)))->toBe([], 'names in tests/Support/pl_migrations.txt with no migration file');
    $sorted = $list;
    sort($sorted);
    expect($list)->toBe($sorted);
    expect(count($list))->toBe(count(array_unique($list)));
});

it('R.5.11 and R.5.12: the schema round trip reads the one PL list and runs every down(), on SQLite too (no skip)', function (): void {
    $source = (string) file_get_contents(base_path('tests/Feature/Modules/Strategy/StrategySchemaTest.php'));

    expect($source)->toContain('$names = PlMigrations::names();');
    expect($source)->toContain('foreach (array_reverse($names) as $name) {');
    // R.5.12 (2026-12-10): the round trip skips no migration's down() any more, on any database.
    expect($source)->not->toMatch('/foreach \(array_reverse\(\$names\) as \$name\) \{\s*if/');
    expect($source)->not->toContain('continue;');
});
