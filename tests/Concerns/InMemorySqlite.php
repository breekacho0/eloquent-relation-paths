<?php

declare(strict_types=1);

namespace Breekacho0\RelationPaths\Tests\Concerns;

use Illuminate\Support\Facades\DB;

/**
 * Named in-memory SQLite connections for relation path tests.
 * Call useInMemorySqlite() after parent::setUp() and restoreInMemorySqlite()
 * from tearDown() (restore is idempotent). Tests keep their own data and
 * scenario-specific tables.
 */
trait InMemorySqlite
{
    private bool $sqliteSnapshotCaptured = false;

    private string $sqliteDefaultBefore = '';

    /** @var array<string, mixed> */
    private array $sqliteConfigBefore = [];

    protected function useInMemorySqlite(string $name, bool $makeDefault = true): void
    {
        if (! $this->sqliteSnapshotCaptured) {
            $this->sqliteSnapshotCaptured = true;
            $this->sqliteDefaultBefore = config()->string('database.default');
        }

        $key = 'database.connections.'.$name;
        $this->sqliteConfigBefore[$name] ??= config($key);

        config([$key => [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => false,
        ]]);
        DB::purge($name);

        if ($makeDefault) {
            config(['database.default' => $name]);
            DB::setDefaultConnection($name);
        }
    }

    protected function restoreInMemorySqlite(): void
    {
        if (! $this->sqliteSnapshotCaptured) {
            return;
        }

        $this->sqliteSnapshotCaptured = false;
        $before = $this->sqliteConfigBefore;
        $this->sqliteConfigBefore = [];

        DB::setDefaultConnection($this->sqliteDefaultBefore);
        config(['database.default' => $this->sqliteDefaultBefore]);

        foreach ($before as $name => $previous) {
            DB::purge($name);
            config(['database.connections.'.$name => $previous]);
        }
    }
}
