<?php

declare(strict_types=1);

namespace Tests\Support;

/** Find the one row of a decoded JSON list whose field has a value; the test fails loudly (not with a null) when there is none. */
final class Pick
{
    /**
     * @param  array<int|string, mixed>  $rows
     * @return array<string, mixed>
     */
    public static function row(array $rows, string $field, mixed $value): array
    {
        foreach ($rows as $row) {
            if (is_array($row) && ($row[$field] ?? null) === $value) {
                return $row;
            }
        }

        throw new \RuntimeException("No row with {$field} = ".json_encode($value));
    }

    /** A database row as an array (null stays null), so tests read columns by name. @return array<string, mixed>|null */
    public static function cols(?object $row): ?array
    {
        return $row === null ? null : (array) $row;
    }
}
