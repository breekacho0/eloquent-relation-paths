<?php

declare(strict_types=1);

namespace Breekacho0\RelationPaths\Tests\TypeFailures;

use Breekacho0\RelationPaths\RelationLoad;
use Breekacho0\RelationPaths\RelationPath;
use Breekacho0\RelationPaths\RelationPaths;
use Breekacho0\RelationPaths\RelationSegment;
use Breekacho0\RelationPaths\Tests\Fixtures\BackendKeyPost;
use Breekacho0\RelationPaths\Tests\Fixtures\BackendKeyPostRelations;
use Breekacho0\RelationPaths\Tests\Fixtures\BackendStaticKeyPostRelations;
use Breekacho0\RelationPaths\Tests\Fixtures\KeyAccount;
use Breekacho0\RelationPaths\Tests\Fixtures\KeyAccountRelations;
use Breekacho0\RelationPaths\Tests\Fixtures\KeyPost;
use Breekacho0\RelationPaths\Tests\Fixtures\KeyPostRelations;
use Breekacho0\RelationPaths\Tests\Fixtures\StaticKeyPost;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/*
 * Expected failures, analysed with phpstan-failures.neon.dist. Every ignore must match an error: PHPStan reports an
 * unmatched ignore, so a clean run proves that each error is raised.
 */

// F1. Subclass segment on a parent query.
function subclassSegmentOnParentQuery(): void
{
    RelationPaths::whereHas(KeyPost::query(), BackendKeyPostRelations::account()); // @phpstan-ignore argument.type
}

// F2. Foreign root.
function foreignRoot(): void
{
    RelationPaths::whereHas(KeyPost::query(), KeyAccountRelations::posts()); // @phpstan-ignore argument.type
    RelationPaths::with(KeyAccount::query(), KeyPostRelations::comments()); // @phpstan-ignore argument.type
}

/**
 * @param  Builder<KeyPost>  $query
 */
function subclassPathOnPlainParentBuilder(Builder $query): void
{
    RelationPaths::whereHas($query, BackendKeyPostRelations::account()->then(KeyAccountRelations::posts())); // @phpstan-ignore argument.type
}

// F3. then() with a segment whose source is not the leaf.
function wrongThen(): void
{
    KeyPostRelations::account()->then(KeyPostRelations::comments()); // @phpstan-ignore argument.type
    KeyPostRelations::account()->then(KeyAccountRelations::posts())->then(KeyAccountRelations::posts()); // @phpstan-ignore argument.type
}

// F4. A subclass load in a parent list.
/**
 * @return list<RelationLoad<KeyPost>>
 */
function subclassLoadInParentList(): array
{
    return [RelationLoad::of(BackendKeyPostRelations::account())]; // @phpstan-ignore return.type
}

// F5. load() of a subclass path on parent models.
/**
 * @param  Collection<int, KeyPost>  $posts
 */
function subclassLoadOnParentModels(Collection $posts, KeyPost $post): void
{
    RelationPaths::load($posts, BackendKeyPostRelations::account()); // @phpstan-ignore argument.type
    RelationPaths::loadModel($post, RelationLoad::of(BackendKeyPostRelations::account())); // @phpstan-ignore argument.type
    RelationPaths::load($posts, KeyPostRelations::comments(), BackendKeyPostRelations::account()); // @phpstan-ignore argument.type
    RelationPaths::load($posts, KeyAccountRelations::posts()); // @phpstan-ignore argument.type
}

// F6. Trait with a subclass segment.
function traitSubclassSegment(): void
{
    KeyPost::query()->whereHasPath(BackendKeyPostRelations::account()); // @phpstan-ignore argument.type
}

// F7. Static model: a subclass segment in a `static` list of the parent.
final class BrokenStaticKeyPost extends StaticKeyPost
{
    /**
     * @return list<RelationLoad<static>>
     */
    public static function brokenLoads(): array
    {
        return [RelationLoad::of(BackendStaticKeyPostRelations::account())]; // @phpstan-ignore return.type
    }
}

// F8. rootModel() no longer keeps the exact class.
/**
 * @return class-string<BackendKeyPost>
 */
function exactRootIsGone(): string
{
    return RelationPath::from(BackendKeyPost::class, KeyPostRelations::account())->rootModel(); // @phpstan-ignore return.type
}

// F9. A Post path is not a path for every Model.
/**
 * @param  RelationSegment<Model, KeyAccount>  $segment
 */
function wantsUniversalSegment(RelationSegment $segment): void {}

function postSegmentIsNotUniversal(): void
{
    wantsUniversalSegment(KeyPostRelations::account()); // @phpstan-ignore argument.type
}
