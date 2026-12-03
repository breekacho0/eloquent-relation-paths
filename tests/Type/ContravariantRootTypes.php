<?php

declare(strict_types=1);

namespace Breekacho0\RelationPaths\Tests\Type;

use Breekacho0\RelationPaths\RelationLoad;
use Breekacho0\RelationPaths\RelationPath;
use Breekacho0\RelationPaths\RelationPathLike;
use Breekacho0\RelationPaths\RelationPaths;
use Breekacho0\RelationPaths\RelationSegment;
use Breekacho0\RelationPaths\Tests\Fixtures\BackendKeyPost;
use Breekacho0\RelationPaths\Tests\Fixtures\BackendKeyPostRelations;
use Breekacho0\RelationPaths\Tests\Fixtures\BackendStaticKeyPost;
use Breekacho0\RelationPaths\Tests\Fixtures\KeyAccount;
use Breekacho0\RelationPaths\Tests\Fixtures\KeyAccountRelations;
use Breekacho0\RelationPaths\Tests\Fixtures\KeyComment;
use Breekacho0\RelationPaths\Tests\Fixtures\KeyPost;
use Breekacho0\RelationPaths\Tests\Fixtures\KeyPostRelations;
use Breekacho0\RelationPaths\Tests\Fixtures\StaticKeyPost;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

use function PHPStan\Testing\assertType;

/*
 * Expected-pass usages for the contravariant root. Analysed only, never executed.
 * Expected failures live in tests/TypeFailures (separate config, see phpstan-failures.neon.dist).
 */

// 1. A segment is a path.
function segmentIsPath(): void
{
    $segment = KeyPostRelations::account();
    assertType('Breekacho0\RelationPaths\RelationSegment<Breekacho0\RelationPaths\Tests\Fixtures\KeyPost, Breekacho0\RelationPaths\Tests\Fixtures\KeyAccount>', $segment);

    assertType('class-string<Illuminate\Database\Eloquent\Model>', $segment->rootModel());
}

/**
 * @param  RelationPathLike<KeyPost, Model>  $path
 */
function acceptsPostPath(RelationPathLike $path): void {}

/**
 * @param  RelationPathLike<BackendKeyPost, Model>  $path
 */
function acceptsBackendPath(RelationPathLike $path): void {}

function segmentAndPathAsArguments(): void
{
    acceptsPostPath(KeyPostRelations::account());
    acceptsPostPath(KeyPostRelations::account()->then(KeyAccountRelations::posts()));
    acceptsBackendPath(KeyPostRelations::account());
    acceptsBackendPath(KeyPostRelations::account()->then(KeyAccountRelations::posts()));
    acceptsBackendPath(BackendKeyPostRelations::account());
    acceptsBackendPath(RelationPath::from(BackendKeyPost::class, KeyPostRelations::account()));
}

// then() from a segment and from a path.
function thenFromSegmentAndPath(): void
{
    $fromSegment = KeyPostRelations::account()->then(KeyAccountRelations::posts());
    assertType('Breekacho0\RelationPaths\RelationPath<Breekacho0\RelationPaths\Tests\Fixtures\KeyPost, Breekacho0\RelationPaths\Tests\Fixtures\KeyPost>', $fromSegment);

    $longer = $fromSegment->then(KeyPostRelations::comments());
    assertType('Breekacho0\RelationPaths\RelationPath<Breekacho0\RelationPaths\Tests\Fixtures\KeyPost, Breekacho0\RelationPaths\Tests\Fixtures\KeyComment>', $longer);

    $explicit = RelationPath::from(BackendKeyPost::class, KeyPostRelations::account())->then(KeyAccountRelations::posts());
    assertType('Breekacho0\RelationPaths\RelationPath<Breekacho0\RelationPaths\Tests\Fixtures\BackendKeyPost, Breekacho0\RelationPaths\Tests\Fixtures\KeyPost>', $explicit);

    $fromSegmentFactory = RelationPath::fromSegment(KeyPostRelations::comments());
    assertType('Breekacho0\RelationPaths\RelationPath<Breekacho0\RelationPaths\Tests\Fixtures\KeyPost, Breekacho0\RelationPaths\Tests\Fixtures\KeyComment>', $fromSegmentFactory);
    assertType('class-string<Illuminate\Database\Eloquent\Model>', $explicit->rootModel());
}

// RelationLoad::of() takes a segment or a path.
function loadOfSegmentOrPath(): void
{
    assertType('Breekacho0\RelationPaths\RelationLoad<Breekacho0\RelationPaths\Tests\Fixtures\KeyPost>', RelationLoad::of(KeyPostRelations::comments()));
    assertType('Breekacho0\RelationPaths\RelationLoad<Breekacho0\RelationPaths\Tests\Fixtures\KeyPost>', RelationLoad::of(KeyPostRelations::account()->then(KeyAccountRelations::posts()))->columns('id'));
    assertType('Breekacho0\RelationPaths\RelationLoad<Breekacho0\RelationPaths\Tests\Fixtures\BackendKeyPost>', RelationLoad::of(BackendKeyPostRelations::account()));
    assertType('Breekacho0\RelationPaths\RelationPathLike<Breekacho0\RelationPaths\Tests\Fixtures\KeyPost, Illuminate\Database\Eloquent\Model>', RelationLoad::of(KeyPostRelations::comments())->path());
}

// Check 4: list<RelationLoad<Post>> fits list<RelationLoad<static>> / list<RelationLoad<Subclass>>.
/**
 * @return list<RelationLoad<BackendKeyPost>>
 */
function parentLoadsForSubclass(): array
{
    return [
        RelationLoad::of(KeyPostRelations::account()),
        RelationLoad::of(BackendKeyPostRelations::account()),
        RelationLoad::of(RelationPath::from(KeyPost::class, KeyPostRelations::comments())),
    ];
}

// Check 2 (positive): a Post path on Builder<Post> and on Builder<BackendPost>.
function staticEntryOnQueries(): void
{
    assertType('Breekacho0\RelationPaths\Tests\Fixtures\KeyPostQuery<Breekacho0\RelationPaths\Tests\Fixtures\KeyPost>', RelationPaths::whereHas(KeyPost::query(), KeyPostRelations::comments()));
    assertType('Breekacho0\RelationPaths\Tests\Fixtures\KeyPostQuery<Breekacho0\RelationPaths\Tests\Fixtures\BackendKeyPost>', RelationPaths::whereHas(BackendKeyPost::query(), KeyPostRelations::comments()));
    assertType('Breekacho0\RelationPaths\Tests\Fixtures\KeyPostQuery<Breekacho0\RelationPaths\Tests\Fixtures\BackendKeyPost>', RelationPaths::whereHas(BackendKeyPost::query(), KeyPostRelations::account()->then(KeyAccountRelations::posts())));
    assertType('Breekacho0\RelationPaths\Tests\Fixtures\KeyPostQuery<Breekacho0\RelationPaths\Tests\Fixtures\BackendKeyPost>', RelationPaths::whereHas(BackendKeyPost::query(), BackendKeyPostRelations::account()));
    assertType('Breekacho0\RelationPaths\Tests\Fixtures\KeyPostQuery<Breekacho0\RelationPaths\Tests\Fixtures\BackendKeyPost>', RelationPaths::whereDoesntHave(BackendKeyPost::query(), KeyPostRelations::comments(), static fn (Builder $q) => $q->where('status', 'paid')));
    assertType('Breekacho0\RelationPaths\Tests\Fixtures\KeyPostQuery<Breekacho0\RelationPaths\Tests\Fixtures\BackendKeyPost>', RelationPaths::has(BackendKeyPost::query(), KeyPostRelations::comments(), '>', 2));
    assertType('Illuminate\Database\Eloquent\Builder<Breekacho0\RelationPaths\Tests\Fixtures\KeyAccount>', RelationPaths::whereHas(KeyAccount::query(), KeyAccountRelations::posts()->then(KeyPostRelations::comments())));

    $query = BackendKeyPost::query()->select('id', 'account_id');
    assertType('Breekacho0\RelationPaths\Tests\Fixtures\KeyPostQuery<Breekacho0\RelationPaths\Tests\Fixtures\BackendKeyPost>', RelationPaths::with(
        $query,
        KeyPostRelations::account(),
        KeyPostRelations::account()->then(KeyAccountRelations::posts()),
        RelationLoad::of(KeyPostRelations::comments())->columns('id', 'post_id'),
    ));
}

// Mixed classes with parent and subclass roots in one call: with() takes the root only from the query.
function mixedClassesOnQuery(): void
{
    RelationPaths::with(
        BackendKeyPost::query(),
        KeyPostRelations::comments(),
        BackendKeyPostRelations::account(),
        KeyPostRelations::account()->then(KeyAccountRelations::posts()),
        RelationLoad::of(BackendKeyPostRelations::account())->columns('id'),
    );
}

/*
 * Known false positive: loadModel() on one model. A model has no generic type to extract the root from,
 * so TModel is inferred from the model and the loads together; PHPStan unions it to the parent and
 * rejects a call whose arguments have different roots (a parent root and a subclass-only root), whether they are
 * bare segments, paths or a mix with RelationLoad. Arguments with one root pass. A call where every argument is
 * wrapped in RelationLoad::of() passes too. Do not split the call: a second call rereads shared relations.
 */
function knownFalsePositiveOnOneModel(BackendKeyPost $post, KeyAccount $account): void
{
    RelationPaths::loadModel($post, KeyPostRelations::comments());
    RelationPaths::loadModel($post, KeyPostRelations::comments(), KeyPostRelations::account());
    RelationPaths::loadModel($post, RelationLoad::of(KeyPostRelations::comments()), RelationLoad::of(BackendKeyPostRelations::account()));
    RelationPaths::loadModel($account, KeyAccountRelations::posts());
    RelationPaths::loadModel($post, KeyPostRelations::comments(), BackendKeyPostRelations::account()); // @phpstan-ignore argument.type (known false positive: mixed classes with parent and subclass roots)
}

/**
 * @param  Builder<BackendKeyPost>  $query
 * @return Builder<BackendKeyPost>
 */
function plainBuilderOfSubclass(Builder $query): Builder
{
    return RelationPaths::whereHas($query, KeyPostRelations::comments());
}

/**
 * @template TPost of KeyPost
 *
 * @param  Builder<TPost>  $query
 * @return Builder<TPost>
 */
function genericBuilder(Builder $query): Builder
{
    return RelationPaths::with(RelationPaths::whereHas($query, KeyPostRelations::comments()), KeyPostRelations::account());
}

// Trait method takes a segment too.
function traitTakesSegment(): void
{
    assertType('Breekacho0\RelationPaths\Tests\Fixtures\KeyPostQuery<Breekacho0\RelationPaths\Tests\Fixtures\BackendKeyPost>', BackendKeyPost::query()->whereHasPath(KeyPostRelations::comments()));
}

// Check 6: load() on models and collections of a subclass.
/**
 * @param  Collection<int, BackendKeyPost>  $posts
 */
function loadOnSubclassCollection(Collection $posts): void
{
    RelationPaths::load($posts, KeyPostRelations::account());
    RelationPaths::load($posts, KeyPostRelations::account()->then(KeyAccountRelations::posts()), RelationLoad::of(KeyPostRelations::comments())->columns('id', 'post_id'));
    RelationPaths::load($posts, KeyPostRelations::comments(), BackendKeyPostRelations::account(), KeyPostRelations::account()->then(KeyAccountRelations::posts()));
}

// Static models: a subclass swaps the first segment.
/**
 * @param  Collection<int, BackendStaticKeyPost>  $posts
 * @param  Collection<int, StaticKeyPost>  $parents
 */
function staticModelLoads(Collection $posts, Collection $parents): void
{
    assertType('list<Breekacho0\RelationPaths\RelationLoad<Breekacho0\RelationPaths\Tests\Fixtures\BackendStaticKeyPost>>', BackendStaticKeyPost::segmentLoads());
    assertType('list<Breekacho0\RelationPaths\RelationLoad<Breekacho0\RelationPaths\Tests\Fixtures\StaticKeyPost>>', StaticKeyPost::explicitRootLoads());

    RelationPaths::load($posts, ...BackendStaticKeyPost::segmentLoads());
    RelationPaths::load($posts, ...BackendStaticKeyPost::explicitRootLoads());
    RelationPaths::load($posts, ...StaticKeyPost::segmentLoads());
    RelationPaths::load($parents, ...StaticKeyPost::segmentLoads());
    RelationPaths::with(BackendStaticKeyPost::query(), ...StaticKeyPost::explicitRootLoads());
}

/**
 * @param  RelationSegment<KeyPost, KeyComment>  $segment
 * @return RelationPath<KeyPost, KeyComment>
 */
function segmentThenKeepsRoot(RelationSegment $segment): RelationPath
{
    return RelationPath::fromSegment($segment);
}
