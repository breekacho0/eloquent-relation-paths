<?php

declare(strict_types=1);

namespace Breekacho0\RelationPaths\Support;

/**
 * Parsing of string SELECT columns for key checks: the root projection and relation loads.
 *
 * @internal
 */
final class ColumnList
{
    /**
     * `*` always selects all columns; `table.*` selects all columns of any table when `$table === null`, otherwise only of the given table.
     */
    public static function isWildcard(string $column, ?string $table = null): bool
    {
        $column = trim($column);

        if ($column === '*') {
            return true;
        }

        if (! str_ends_with($column, '.*')) {
            return false;
        }

        return $table === null || trim(substr($column, 0, -2), ' `"') === $table;
    }

    /**
     * Result column names for key checks.
     *
     * @param  array<array-key, mixed>  $columns
     * @return list<string>|null null means all columns; Expression columns yield no names,
     *                           so a projection made only of them cannot be verified and is not treated as "all columns"
     */
    public static function names(array $columns): ?array
    {
        $names = [];

        foreach ($columns as $column) {
            if (! is_string($column)) {
                continue;
            }

            if (self::isWildcard($column)) {
                return null;
            }

            $names[] = self::resultName($column);
        }

        return $columns === [] ? null : $names;
    }

    /**
     * Column name in the result: `table.id as key` → `key`, `table.id` → `id`.
     */
    public static function resultName(string $column): string
    {
        $column = trim($column);
        $result = $column;

        if (stripos($column, 'as') !== false) {
            $parts = preg_split('/\s+as\s+/i', $column);
            $result = is_array($parts) ? end($parts) : $column;
        }

        $dot = strrpos($result, '.');

        return trim($dot === false ? $result : substr($result, $dot + 1), ' `"');
    }
}
