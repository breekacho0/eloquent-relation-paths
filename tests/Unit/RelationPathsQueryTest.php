<?php

declare(strict_types=1);

namespace Breekacho0\RelationPaths\Tests\Unit;

use Breekacho0\RelationPaths\Exceptions\InvalidRelationPath;
use Breekacho0\RelationPaths\RelationLoad;
use Breekacho0\RelationPaths\RelationLoads;
use Breekacho0\RelationPaths\RelationPath;
use Breekacho0\RelationPaths\RelationPaths;
use Breekacho0\RelationPaths\Tests\Fixtures\BackendKeyPost;
use Breekacho0\RelationPaths\Tests\Fixtures\BackendKeyPostRelations;
use Breekacho0\RelationPaths\Tests\Fixtures\KeyAccount;
use Breekacho0\RelationPaths\Tests\Fixtures\KeyAccountRelations;
use Breekacho0\RelationPaths\Tests\Fixtures\KeyPost;
use Breekacho0\RelationPaths\Tests\Fixtures\KeyPostRelations;
use Breekacho0\RelationPaths\Tests\Fixtures\NoSqlModelConnection;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use PHPUnit\Framework\TestCase;

final class RelationPathsQueryTest extends TestCase
{
    public function test_with_equals_old_compile(): void
    {
        $this->withoutSql(function (): void {
            $segment = KeyPostRelations::account();

            $new = RelationPaths::with(KeyPost::query()->select(['id', 'account_id']), $segment);
            $old = KeyPost::query()->select(['id', 'account_id']);
            $old->with(RelationLoads::forModel(KeyPost::class)->compile($old, RelationLoad::of(RelationPath::from(KeyPost::class, $segment))));

            self::assertSame($old->toSql(), $new->toSql());
            self::assertSame(array_keys($old->getEagerLoads()), array_keys($new->getEagerLoads()));
            self::assertSame(['account'], array_keys($new->getEagerLoads()));
        });
    }

    public function test_with_without_select_behaves_like_select_star(): void
    {
        $this->withoutSql(function (): void {
            $plain = RelationPaths::with(KeyPost::query(), KeyPostRelations::account());
            $star = RelationPaths::with(KeyPost::query()->select('*'), KeyPostRelations::account());

            self::assertSame($star->toSql(), $plain->toSql());
            self::assertSame(['account'], array_keys($plain->getEagerLoads()));
            self::assertSame(['account'], array_keys($star->getEagerLoads()));
        });
    }

    public function test_where_has_matches_laravel(): void
    {
        $this->withoutSql(function (): void {
            $callback = static fn (Builder $query): Builder => $query->where('name', 'x');

            $expected = KeyPost::query()->whereHas('account.posts', $callback);
            $actual = RelationPaths::whereHas(KeyPost::query(), $this->path(), $callback);

            $this->assertSameQuery($expected, $actual);
            self::assertStringContainsString('exists', $actual->toSql());
        });
    }

    public function test_or_where_has_matches_laravel(): void
    {
        $this->withoutSql(function (): void {
            $expected = KeyPost::query()->where('id', 1)->orWhereHas('account.posts');
            $actual = RelationPaths::orWhereHas(KeyPost::query()->where('id', 1), $this->path());

            $this->assertSameQuery($expected, $actual);
            self::assertStringContainsString('or exists', $actual->toSql());
        });
    }

    public function test_where_doesnt_have_matches_laravel(): void
    {
        $this->withoutSql(function (): void {
            $expected = KeyPost::query()->whereDoesntHave('account.posts');
            $actual = RelationPaths::whereDoesntHave(KeyPost::query(), $this->path());

            $this->assertSameQuery($expected, $actual);
            self::assertStringContainsString('not exists', $actual->toSql());
        });
    }

    public function test_has_matches_laravel(): void
    {
        $this->withoutSql(function (): void {
            $expected = KeyPost::query()->has('account.posts', '>=', 2);
            $actual = RelationPaths::has(KeyPost::query(), $this->path(), '>=', 2);

            $this->assertSameQuery($expected, $actual);
        });
    }

    public function test_segment_is_a_one_step_path(): void
    {
        $this->withoutSql(function (): void {
            $segment = KeyPostRelations::account();

            self::assertSame('account', $segment->toString());
            self::assertSame(KeyPost::class, $segment->rootModel());
            self::assertSame([$segment], $segment->segments());
            self::assertSame($segment, $segment->toLoad()->path());
        });
    }

    public function test_with_accepts_segments_paths_and_loads_on_subclass_query(): void
    {
        $this->withoutSql(function (): void {
            $query = RelationPaths::with(
                BackendKeyPost::query()->select('id', 'account_id'),
                KeyPostRelations::account(),
                KeyPostRelations::account()->then(KeyAccountRelations::posts()),
                RelationLoad::of(BackendKeyPostRelations::account())->columns('id'),
            );

            self::assertSame(['account', 'account.posts'], array_keys($query->getEagerLoads()));
        });
    }

    public function test_subclass_segment_on_parent_query_throws_at_runtime(): void
    {
        $this->withoutSql(function (): void {
            $this->expectException(InvalidRelationPath::class);

            RelationPaths::whereHas(KeyPost::query(), BackendKeyPostRelations::account()); // @phpstan-ignore argument.type (intentional: subclass segment on a parent query)
        });
    }

    public function test_foreign_root_throws_invalid_relation_path(): void
    {
        $this->withoutSql(function (): void {
            $foreign = RelationPath::from(KeyAccount::class, KeyAccountRelations::posts());

            $this->expectException(InvalidRelationPath::class);

            RelationPaths::whereHas(KeyPost::query(), $foreign); // @phpstan-ignore argument.type (intentional: a path of a foreign root)
        });
    }

    /**
     * @return RelationPath<KeyPost, KeyPost>
     */
    private function path(): RelationPath
    {
        return RelationPath::from(KeyPost::class, KeyPostRelations::account())->then(KeyAccountRelations::posts());
    }

    /**
     * @param  Builder<KeyPost>  $expected
     * @param  Builder<KeyPost>  $actual
     */
    private function assertSameQuery(Builder $expected, Builder $actual): void
    {
        self::assertSame($expected->toSql(), $actual->toSql());
        self::assertSame($expected->getBindings(), $actual->getBindings());
    }

    /**
     * @param  Closure(): void  $test
     */
    private function withoutSql(Closure $test): void
    {
        $restore = NoSqlModelConnection::install();
        try {
            $test();
        } finally {
            $restore();
        }
    }
}
