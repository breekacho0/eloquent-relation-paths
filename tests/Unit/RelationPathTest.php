<?php

declare(strict_types=1);

namespace Breekacho0\RelationPaths\Tests\Unit;

use Breekacho0\RelationPaths\Exceptions\InvalidRelationPath;
use Breekacho0\RelationPaths\RelationPath;
use Breekacho0\RelationPaths\RelationResolver;
use Breekacho0\RelationPaths\RelationSegment;
use Breekacho0\RelationPaths\Tests\Fixtures\BackendKeyPost;
use Breekacho0\RelationPaths\Tests\Fixtures\BackendKeyPostRelations;
use Breekacho0\RelationPaths\Tests\Fixtures\KeyAccount;
use Breekacho0\RelationPaths\Tests\Fixtures\KeyAccountRelations;
use Breekacho0\RelationPaths\Tests\Fixtures\KeyComment;
use Breekacho0\RelationPaths\Tests\Fixtures\KeyPost;
use Breekacho0\RelationPaths\Tests\Fixtures\KeyPostRelations;
use Breekacho0\RelationPaths\Tests\Fixtures\NoSqlModelConnection;
use Breekacho0\RelationPaths\Tests\Fixtures\WrongRelatedRelations;
use Illuminate\Database\Eloquent\Model;
use PHPUnit\Framework\TestCase;

final class RelationPathTest extends TestCase
{
    public function test_builds_nested_path_from_related_model(): void
    {
        $restoreResolver = NoSqlModelConnection::install();
        try {
            $path = RelationPath::from(KeyPost::class, KeyPostRelations::account())->then(KeyAccountRelations::posts());

            self::assertSame('account.posts', $path->toString());
            self::assertSame(KeyPost::class, $path->rootModel());
            self::assertSame(['account', 'posts'], array_map(
                static fn (RelationSegment $segment): string => $segment->name(),
                $path->segments(),
            ));
        } finally {
            $restoreResolver();
        }
    }

    public function test_segment_then_builds_same_path_as_from(): void
    {
        $restoreResolver = NoSqlModelConnection::install();
        try {
            $path = KeyPostRelations::account()->then(KeyAccountRelations::posts());
            $viaFrom = RelationPath::from(KeyPost::class, KeyPostRelations::account())->then(KeyAccountRelations::posts());

            self::assertSame('account.posts', $path->toString());
            self::assertSame($viaFrom->toString(), $path->toString());
            self::assertSame($viaFrom->rootModel(), $path->rootModel());
            self::assertEquals($viaFrom->segments(), $path->segments());
        } finally {
            $restoreResolver();
        }
    }

    public function test_rejects_incompatible_next_segment(): void
    {
        $restoreResolver = NoSqlModelConnection::install();
        try {
            $this->expectException(InvalidRelationPath::class);
            RelationPath::from(KeyPost::class, KeyPostRelations::account())->then(KeyPostRelations::account()); // @phpstan-ignore argument.type (intentional: segment source does not match the path leaf)
        } finally {
            $restoreResolver();
        }
    }

    public function test_cache_hit_does_not_skip_source_and_related_checks(): void
    {
        $restoreResolver = NoSqlModelConnection::install();
        try {
            $resolver = new RelationResolver;
            $post = new KeyPost;
            self::assertSame(KeyAccount::class, $resolver->resolve(KeyPostRelations::account(), $post));

            foreach ([WrongRelatedRelations::accountFromWrongSource(), WrongRelatedRelations::accountAsComment()] as $segment) {
                try {
                    $resolver->resolve($segment, $post);
                    self::fail('Expected InvalidRelationPath.');
                } catch (InvalidRelationPath) {
                    self::addToAssertionCount(1);
                }
            }
        } finally {
            $restoreResolver();
        }
    }

    public function test_rejects_method_that_is_missing_or_not_a_relation(): void
    {
        $restoreResolver = NoSqlModelConnection::install();
        try {
            $resolver = new RelationResolver;

            foreach ([KeyPostRelations::notRelation(), KeyPostRelations::missing()] as $segment) {
                try {
                    $resolver->resolve($segment, new KeyPost);
                    self::fail("Expected InvalidRelationPath for {$segment->name()}.");
                } catch (InvalidRelationPath $e) {
                    self::assertStringContainsString($segment->name(), $e->getMessage());
                }
            }
        } finally {
            $restoreResolver();
        }
    }

    public function test_rejects_wrong_declared_related_model(): void
    {
        $restoreResolver = NoSqlModelConnection::install();
        try {
            try {
                (new RelationResolver)->resolve(WrongRelatedRelations::accountAsComment(), new KeyPost);
                self::fail('Expected InvalidRelationPath.');
            } catch (InvalidRelationPath $e) {
                self::assertStringContainsString(KeyComment::class, $e->getMessage());
                self::assertStringContainsString(KeyAccount::class, $e->getMessage());
            }
        } finally {
            $restoreResolver();
        }
    }

    public function test_rejects_over_general_related_declaration_resolved_first_on_subclass_source(): void
    {
        $restoreResolver = NoSqlModelConnection::install();
        try {
            $resolver = new RelationResolver;

            try {
                $resolver->resolve(WrongRelatedRelations::overGeneralAccount(), new BackendKeyPost);
                self::fail('Expected InvalidRelationPath.');
            } catch (InvalidRelationPath $e) {
                self::assertStringContainsString(KeyAccount::class, $e->getMessage());
            }

            self::assertSame(KeyAccount::class, $resolver->resolve(KeyPostRelations::account(), new BackendKeyPost));
            $this->expectException(InvalidRelationPath::class);
            $resolver->resolve(WrongRelatedRelations::overGeneralAccount(), new BackendKeyPost);
        } finally {
            $restoreResolver();
        }
    }

    public function test_explicit_backend_root_is_kept_for_parent_segment(): void
    {
        $restoreResolver = NoSqlModelConnection::install();
        try {
            self::assertSame(BackendKeyPost::class, self::backendRoot(KeyPostRelations::account()));

            $path = RelationPath::from(BackendKeyPost::class, KeyPostRelations::account())->then(KeyAccountRelations::posts());
            self::assertSame(BackendKeyPost::class, $path->rootModel());
            self::assertSame('account.posts', $path->toString());

            self::assertSame(KeyPost::class, RelationPath::from(KeyPost::class, KeyPostRelations::account())->rootModel());
            self::assertSame(BackendKeyPost::class, RelationPath::from(BackendKeyPost::class, BackendKeyPostRelations::account())->rootModel());
        } finally {
            $restoreResolver();
        }
    }

    public function test_explicit_root_incompatible_with_first_segment_source_is_rejected(): void
    {
        $restoreResolver = NoSqlModelConnection::install();
        try {
            foreach ([[KeyAccount::class, KeyPostRelations::account()], [KeyPost::class, BackendKeyPostRelations::account()]] as [$root, $segment]) {
                try {
                    RelationPath::from($root, $segment);
                    self::fail('Expected InvalidRelationPath.');
                } catch (InvalidRelationPath $e) {
                    self::assertStringContainsString($root, $e->getMessage());
                }
            }
        } finally {
            $restoreResolver();
        }
    }

    /**
     * @param  RelationSegment<BackendKeyPost, KeyAccount>  $segment
     * @return class-string<Model>
     */
    private static function backendRoot(RelationSegment $segment): string
    {
        return RelationPath::from(BackendKeyPost::class, $segment)->rootModel();
    }
}
