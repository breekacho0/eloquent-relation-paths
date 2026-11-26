<?php

declare(strict_types=1);

namespace Breekacho0\RelationPaths\Tests\Unit;

use Breekacho0\RelationPaths\Exceptions\InvalidRelationPath;
use Breekacho0\RelationPaths\RelationPath;
use Breekacho0\RelationPaths\Tests\Fixtures\KeyAccount;
use Breekacho0\RelationPaths\Tests\Fixtures\KeyAccountRelations;
use Breekacho0\RelationPaths\Tests\Fixtures\KeyCommentQuery;
use Breekacho0\RelationPaths\Tests\Fixtures\KeyPost;
use Breekacho0\RelationPaths\Tests\Fixtures\KeyPostRelations;
use Breekacho0\RelationPaths\Tests\Fixtures\NoSqlModelConnection;
use Illuminate\Database\Eloquent\Builder;
use PHPUnit\Framework\TestCase;

final class WhereHasPathTest extends TestCase
{
    public function test_correct_path_matches_string_where_has(): void
    {
        $this->withoutSql(function (): void {
            $path = RelationPath::from(KeyPost::class, KeyPostRelations::comments());

            $typed = KeyPost::query()->whereHasPath($path, static fn (Builder $q) => $q->where('status', 'paid'));
            $plain = KeyPost::query()->whereHas('comments', static fn (Builder $q) => $q->where('status', 'paid'));

            self::assertStringContainsString('exists', $typed->toSql());
            self::assertSame($plain->toSql(), $typed->toSql());
            self::assertSame($plain->getBindings(), $typed->getBindings());
            self::assertSame(['paid'], $typed->getBindings());
        });
    }

    public function test_wrong_root_throws_without_sql(): void
    {
        $this->withoutSql(function (): void {
            $this->expectException(InvalidRelationPath::class);

            KeyPost::query()->whereHasPath(RelationPath::from(KeyAccount::class, KeyAccountRelations::posts())); // @phpstan-ignore argument.type (intentional: wrong root)
        });
    }

    public function test_callback_receives_related_custom_builder(): void
    {
        $this->withoutSql(function (): void {
            $received = null;
            $path = RelationPath::from(KeyPost::class, KeyPostRelations::comments());

            $query = KeyPost::query()->whereHasPath($path, static function (Builder $q) use (&$received): void {
                $received = $q;
            });
            $query->toSql();

            self::assertInstanceOf(KeyCommentQuery::class, $received);
        });
    }

    private function withoutSql(callable $test): void
    {
        $restore = NoSqlModelConnection::install();

        try {
            $test();
        } finally {
            $restore();
        }
    }
}
