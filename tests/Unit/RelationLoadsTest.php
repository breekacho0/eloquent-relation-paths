<?php

declare(strict_types=1);

namespace Breekacho0\RelationPaths\Tests\Unit;

use Breekacho0\RelationPaths\Exceptions\InvalidRelationPath;
use Breekacho0\RelationPaths\Exceptions\MissingRelationKey;
use Breekacho0\RelationPaths\Exceptions\UnsupportedRelationType;
use Breekacho0\RelationPaths\RelationLoad;
use Breekacho0\RelationPaths\RelationLoads;
use Breekacho0\RelationPaths\RelationPath;
use Breekacho0\RelationPaths\RelationResolver;
use Breekacho0\RelationPaths\Tests\Fixtures\BackendKeyPost;
use Breekacho0\RelationPaths\Tests\Fixtures\BackendKeyPostRelations;
use Breekacho0\RelationPaths\Tests\Fixtures\KeyAccountRelations;
use Breekacho0\RelationPaths\Tests\Fixtures\KeyPost;
use Breekacho0\RelationPaths\Tests\Fixtures\KeyPostRelations;
use Breekacho0\RelationPaths\Tests\Fixtures\NoSqlModelConnection;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Eloquent\Relations\Relation as EloquentRelation;
use PHPUnit\Framework\TestCase;

final class RelationLoadsTest extends TestCase
{
    public function test_accepts_wildcards_empty_select_qualified_key_and_alias(): void
    {
        $this->withoutSql(function (): void {
            $path = RelationPath::from(KeyPost::class, KeyPostRelations::account());
            $variants = [
                [KeyPost::query(), []],
                [KeyPost::query()->select('*'), []],
                [KeyPost::query()->select('key_posts.*'), []],
                [KeyPost::query()->select('key_posts.account_id'), []],
                [KeyPost::query()->select('some_source_column as account_id'), []],
                [KeyPost::query(), ['id', 'name']],
                [KeyPost::query()->select('account_id'), ['*']],
                [KeyPost::query()->select('account_id'), ['key_accounts.*']],
                [KeyPost::query()->select('account_id'), ['key_accounts.id']],
                [KeyPost::query()->select('account_id'), ['some_source as id']],
            ];

            foreach ($variants as [$query, $columns]) {
                $map = $this->compile($query, RelationLoad::of($path)->columns(...$columns));
                self::assertSame(['account'], array_keys($map));
            }

            $map = $this->compile(KeyPost::query(), RelationLoad::of($path)->columns());
            self::assertSame(['account'], array_keys($map));
        });
    }

    public function test_rejects_alias_that_hides_hydration_key(): void
    {
        $this->withoutSql(function (): void {
            $this->assertMissing(
                'account',
                'account_id',
                fn () => $this->compile(
                    KeyPost::query()->select('id', 'account_id as account_key'),
                    RelationLoad::of(RelationPath::from(KeyPost::class, KeyPostRelations::account()))->columns('id'),
                ),
            );
        });
    }

    public function test_rejects_missing_parent_and_child_keys_before_query(): void
    {
        $this->withoutSql(function (): void {
            $account = RelationPath::from(KeyPost::class, KeyPostRelations::account());
            $comments = RelationPath::from(KeyPost::class, KeyPostRelations::comments());

            $this->assertMissing('account', 'account_id', fn () => $this->compile(
                KeyPost::query()->select('id'),
                RelationLoad::of($account)->columns('id'),
            ));
            $this->assertMissing('account', 'id', fn () => $this->compile(
                KeyPost::query()->select('account_id'),
                RelationLoad::of($account)->columns('name'),
            ));
            $this->assertMissing('comments', 'id', fn () => $this->compile(
                KeyPost::query()->select('account_id'),
                RelationLoad::of($comments)->columns('post_id'),
            ));
            $this->assertMissing('comments', 'post_id', fn () => $this->compile(
                KeyPost::query(),
                RelationLoad::of($comments)->columns('id'),
            ));
        });
    }

    public function test_rejects_expression_only_select_missing_key_but_accepts_mixed_select(): void
    {
        $this->withoutSql(function (): void {
            $path = RelationPath::from(KeyPost::class, KeyPostRelations::account());

            $this->assertMissing('account', 'account_id', fn () => $this->compile(
                KeyPost::query()->selectRaw('id'),
                RelationLoad::of($path)->columns('id'),
            ));
            $map = $this->compile(
                KeyPost::query()->select('account_id')->selectRaw('1 as one'),
                RelationLoad::of($path)->columns('id'),
            );
            self::assertSame(['account'], array_keys($map));
        });
    }

    public function test_relation_defined_select_is_checked_unless_explicit_columns_replace_it(): void
    {
        $this->withoutSql(function (): void {
            $path = RelationPath::from(KeyPost::class, KeyPostRelations::accountNameOnly());

            $this->assertMissing('accountNameOnly', 'id', fn () => $this->compile(
                KeyPost::query()->select('account_id'),
                RelationLoad::of($path),
            ));
            $this->assertMissing('accountNameOnly', 'id', fn () => $this->compile(
                KeyPost::query()->select('account_id'),
                RelationLoad::of($path)->columns(),
            ));

            $map = $this->compile(
                KeyPost::query()->select('account_id'),
                RelationLoad::of($path)->columns('id', 'name'),
            );
            self::assertSame(['accountNameOnly'], array_keys($map));
        });
    }

    public function test_explicit_wildcard_replaces_relation_defined_select(): void
    {
        $this->withoutSql(function (): void {
            $path = RelationPath::from(KeyPost::class, KeyPostRelations::accountNameOnly());

            foreach ([['*'], ['key_accounts.*']] as $columns) {
                $map = $this->compile(
                    KeyPost::query()->select('account_id'),
                    RelationLoad::of($path)->columns(...$columns),
                );

                self::assertSame(['accountNameOnly'], array_keys($map));

                $relation = Relation::noConstraints(
                    static fn () => (new KeyPost)->accountNameOnly(),
                );

                $map['accountNameOnly']($relation);

                self::assertSame($columns, $relation->getQuery()->getQuery()->columns);
            }
        });
    }

    public function test_explicit_wildcard_on_intermediate_segment_provides_key_for_next_segment(): void
    {
        $this->withoutSql(function (): void {
            $prefix = RelationPath::from(KeyPost::class, KeyPostRelations::accountNameOnly());

            $map = $this->compile(
                KeyPost::query()->select('account_id'),
                RelationLoad::of($prefix)->columns('*'),
                RelationLoad::of($prefix->then(KeyAccountRelations::posts()))->columns('id', 'account_id'),
            );

            self::assertSame(['accountNameOnly', 'accountNameOnly.posts'], array_keys($map));
        });
    }

    public function test_intermediate_segment_uses_relation_defined_select_for_next_segment(): void
    {
        $this->withoutSql(function (): void {
            $path = RelationPath::from(KeyPost::class, KeyPostRelations::accountNameOnly())->then(KeyAccountRelations::posts());

            $this->assertMissing('accountNameOnly.posts', 'id', fn () => $this->compile(
                KeyPost::query()->select('account_id'),
                RelationLoad::of($path)->columns('id', 'account_id'),
            ));
        });
    }

    public function test_nested_parent_columns_come_from_previous_load(): void
    {
        $this->withoutSql(function (): void {
            $account = RelationLoad::of(RelationPath::from(KeyPost::class, KeyPostRelations::account()));
            $posts = RelationLoad::of(RelationPath::from(KeyPost::class, KeyPostRelations::account())->then(KeyAccountRelations::posts()));

            $map = $this->compile(KeyPost::query(), $account->columns('id'), $posts->columns('id', 'account_id'));
            self::assertSame(['account', 'account.posts'], array_keys($map));

            $this->assertMissing('account.posts', 'account_id', fn () => $this->compile(
                KeyPost::query(),
                $account->columns('id'),
                $posts->columns('id', 'title'),
            ));
            $this->assertMissing('account', 'id', fn () => $this->compile(
                KeyPost::query(),
                $account->columns('name'),
                $posts->columns('id', 'account_id'),
            ));
        });
    }

    public function test_rejects_polymorphic_relation_before_query(): void
    {
        $this->withoutSql(function (): void {
            try {
                (new RelationResolver)->resolve(KeyPostRelations::subject(), new KeyPost);
                self::fail('Expected InvalidRelationPath');
            } catch (InvalidRelationPath $e) {
                self::assertStringContainsString('subject', $e->getMessage());
                self::assertStringContainsString('polymorphic', $e->getMessage());
            }

            $this->expectException(InvalidRelationPath::class);
            RelationPath::from(KeyPost::class, KeyPostRelations::subject());
        });
    }

    public function test_supports_belongs_to_many_projection_and_rejects_morph_to_many_projection(): void
    {
        $this->withoutSql(function (): void {
            $path = RelationPath::from(KeyPost::class, KeyPostRelations::watchers());

            $map = $this->compile(KeyPost::query()->select('id'), RelationLoad::of($path)->columns('id', 'name'));
            self::assertSame(['watchers'], array_keys($map));
            $relation = Relation::noConstraints(static fn (): mixed => (new KeyPost)->watchers());
            $map['watchers']($relation);
            self::assertSame(['key_accounts.id', 'key_accounts.name'], $relation->getQuery()->getQuery()->columns);

            $parentOnly = $this->compile(KeyPost::query()->select('id'), RelationLoad::of($path)->columns('id'));
            self::assertSame(['watchers'], array_keys($parentOnly));

            $childOnly = $this->compile(KeyPost::query(), RelationLoad::of($path)->columns('id', 'name'));
            self::assertSame(['watchers'], array_keys($childOnly));

            $allColumns = $this->compile(KeyPost::query(), RelationLoad::of($path)->columns('*'));
            $wildcardRelation = Relation::noConstraints(static fn (): mixed => (new KeyPost)->watchers());
            $allColumns['watchers']($wildcardRelation);
            self::assertSame(['key_accounts.*'], $wildcardRelation->getQuery()->getQuery()->columns);

            $aliased = $this->compile(KeyPost::query(), RelationLoad::of($path)->columns('id', 'name as display_name'));
            $aliasRelation = Relation::noConstraints(static fn (): mixed => (new KeyPost)->watchers());
            $aliased['watchers']($aliasRelation);
            self::assertSame(['key_accounts.id', 'key_accounts.name as display_name'], $aliasRelation->getQuery()->getQuery()->columns);

            $qualified = $this->compile(KeyPost::query(), RelationLoad::of($path)->columns('id', 'key_accounts.name'));
            $qualifiedRelation = Relation::noConstraints(static fn (): mixed => (new KeyPost)->watchers());
            $qualified['watchers']($qualifiedRelation);
            self::assertSame(['key_accounts.id', 'key_accounts.name'], $qualifiedRelation->getQuery()->getQuery()->columns);

            $customPath = RelationPath::from(KeyPost::class, KeyPostRelations::customWatchers());
            $custom = $this->compile(KeyPost::query()->select('slug'), RelationLoad::of($customPath)->columns('code', 'name'));
            self::assertSame(['customWatchers'], array_keys($custom));
            $this->assertMissing('customWatchers', 'slug', fn () => $this->compile(
                KeyPost::query()->select('id'),
                RelationLoad::of($customPath)->columns('code', 'name'),
            ));
            $this->assertMissing('customWatchers', 'code', fn () => $this->compile(
                KeyPost::query()->select('slug'),
                RelationLoad::of($customPath)->columns('id', 'name'),
            ));

            $unsupported = RelationPath::from(KeyPost::class, KeyPostRelations::morphWatchers());
            try {
                $this->compile(KeyPost::query(), RelationLoad::of($unsupported)->columns('id'));
                self::fail('Expected UnsupportedRelationType');
            } catch (UnsupportedRelationType $e) {
                self::assertSame('morphWatchers', $e->relationPath);
                self::assertStringContainsString('MorphToMany', $e->getMessage());
            }
        });
    }

    public function test_rejects_subclass_root_path_at_parent_root_before_query(): void
    {
        $this->withoutSql(function (): void {
            $path = RelationPath::from(BackendKeyPost::class, BackendKeyPostRelations::account());

            $this->expectException(InvalidRelationPath::class);
            $this->expectExceptionMessage('is rooted at '.BackendKeyPost::class);

            RelationLoads::forModel(KeyPost::class)->compile(KeyPost::query(), RelationLoad::of($path)); // @phpstan-ignore argument.type (intentional: a subclass-root path at a parent root)
        });
    }

    public function test_accepts_parent_root_path_at_subclass_root(): void
    {
        $this->withoutSql(function (): void {
            $map = RelationLoads::forModel(BackendKeyPost::class)->compile(
                BackendKeyPost::query()->select('id', 'account_id'),
                RelationLoad::of(RelationPath::from(KeyPost::class, KeyPostRelations::account()))->columns('id'),
            );

            self::assertSame(['account'], array_keys($map));
        });
    }

    public function test_compile_columns_matches_compile_for_same_select(): void
    {
        $this->withoutSql(function (): void {
            $load = RelationLoad::of(RelationPath::from(KeyPost::class, KeyPostRelations::account()))->columns('id', 'name');

            $viaQuery = $this->compile(KeyPost::query()->select(['id', 'account_id']), $load);
            $viaColumns = RelationLoads::forModel(KeyPost::class)->compileColumns(['id', 'account_id'], $load);

            self::assertSame(array_keys($viaQuery), array_keys($viaColumns));
            self::assertSame(
                $this->selectedColumns($viaQuery['account']),
                $this->selectedColumns($viaColumns['account']),
            );
            self::assertSame(['id', 'name'], $this->selectedColumns($viaColumns['account']));
        });
    }

    public function test_compile_columns_null_skips_only_root_key_check(): void
    {
        $this->withoutSql(function (): void {
            $path = RelationPath::from(KeyPost::class, KeyPostRelations::account());
            $loads = RelationLoads::forModel(KeyPost::class);

            self::assertSame(['account'], array_keys($loads->compileColumns(null, RelationLoad::of($path))));
            $this->assertMissing('account', 'id', fn () => $loads->compileColumns(null, RelationLoad::of($path)->columns('name')));
        });
    }

    public function test_compile_columns_empty_list_means_no_columns(): void
    {
        $this->withoutSql(function (): void {
            $path = RelationPath::from(KeyPost::class, KeyPostRelations::account());

            $this->assertMissing('account', 'account_id', fn () => RelationLoads::forModel(KeyPost::class)->compileColumns([], RelationLoad::of($path)));
        });
    }

    /**
     * @param  Closure(Relation<*, *, *>): mixed  $constraint
     * @return list<mixed>
     */
    private function selectedColumns(Closure $constraint): array
    {
        $relation = (new KeyPost)->account();
        $constraint($relation);

        return array_values($relation->getQuery()->getQuery()->columns ?? []);
    }

    /**
     * @param  Builder<KeyPost>  $query
     * @param  RelationLoad<KeyPost>  ...$loads
     * @return array<string, Closure(Relation<*, *, *>): mixed>
     */
    private function compile(Builder $query, RelationLoad ...$loads): array
    {
        return RelationLoads::forModel(KeyPost::class)->compile($query, ...$loads);
    }

    /**
     * @param  Closure(): mixed  $call
     */
    private function assertMissing(string $path, string $column, Closure $call): void
    {
        try {
            $call();
            self::fail('Expected MissingRelationKey');
        } catch (MissingRelationKey $e) {
            self::assertSame($path, $e->relationPath);
            self::assertSame($column, $e->column);
        }
    }

    /**
     * @param  Closure(): void  $test
     */
    private function withoutSql(Closure $test): void
    {
        $restore = NoSqlModelConnection::install();
        $morphMap = EloquentRelation::morphMap();
        $requiresMorphMap = EloquentRelation::requiresMorphMap();

        EloquentRelation::morphMap(['key-post' => KeyPost::class]);
        try {
            $test();
        } finally {
            EloquentRelation::morphMap($morphMap, false);
            EloquentRelation::requireMorphMap($requiresMorphMap);
            $restore();
        }
    }
}
