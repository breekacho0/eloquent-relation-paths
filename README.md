# Eloquent Relation Paths

[![tests](https://github.com/breekacho0/eloquent-relation-paths/actions/workflows/tests.yml/badge.svg)](https://github.com/breekacho0/eloquent-relation-paths/actions/workflows/tests.yml)
[![static](https://github.com/breekacho0/eloquent-relation-paths/actions/workflows/static.yml/badge.svg)](https://github.com/breekacho0/eloquent-relation-paths/actions/workflows/static.yml)
[![license: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)

Typed, statically analysable relation paths for Eloquent.

## The problem

Eloquent refers to relations by string: `with('account.profile')`, `whereHas('comments')`, `load('author')`.
A typo, a renamed relation or a path starting from the wrong model is invisible to static analysis as soon
as the string is not a literal at the call site: a list returned from a method, an `array $with` parameter,
`load()` / `loadMissing()`, or anything inside a custom query builder. It fails at runtime, or worse, silently
loads nothing.

## The solution

A relation is described once by a small typed value, a **segment**: `RelationSegment<TSource, TRelated>`.
Segments are chained into a **path**: `RelationPath<TRoot, TLeaf>`. Paths are plain objects, so they can be
passed through layers, stored in constants and checked by PHPStan like any other typed value. At runtime the
package checks every segment against the real model before any SQL is built.

- PHPStan rejects a path with the wrong root model or a segment that does not start where the previous one ended.
- `whereHasPath()` and `RelationLoads::compile()` verify the path against the real relations before SQL.
- `RelationLoad` describes an eager load with optional columns; `RelationLoads::compile()` verifies that the keys needed to hydrate it are selected.
- Relation metadata is cached per process and can be compiled into a file for production.

The package was extracted from a production Laravel application. It is the foundation of
`breekacho0/eloquent-repository`, which builds on it.

## Requirements

- PHP ^8.3
- Laravel 11.27.1 or later (`ServiceProvider::optimizes()` is required), 12 or 13

The service provider is auto-discovered.

## Installation

Until the package is on Packagist, install it from GitHub by adding a `vcs` repository to your `composer.json`:

```json
{
    "repositories": [
        {"type": "vcs", "url": "https://github.com/breekacho0/eloquent-relation-paths"}
    ]
}
```

```bash
composer require breekacho0/eloquent-relation-paths:^0.1
```

## Quick start

Take a `Post` that has many `Comment`s and belongs to an `Account`:

```php
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Post extends Model
{
    /** @return BelongsTo<Account, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'account_id');
    }

    /** @return HasMany<Comment, $this> */
    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class, 'post_id');
    }
}

class Comment extends Model
{
    // table `comments` with `post_id`, `status`
}

class Account extends Model
{
    /** @return HasMany<Post, $this> */
    public function posts(): HasMany
    {
        return $this->hasMany(Post::class, 'account_id');
    }
}
```

### 1. Declare segments

One class per source model, one public static method without parameters per relation. The class name must end
with `Relations` (this matters for the compiled cache, see below). Every public static method of such a class is
treated as a segment factory, so do not add other public static helpers to it.

```php
use Breekacho0\RelationPaths\RelationSegment;

final class PostRelations
{
    /** @return RelationSegment<Post, Account> */
    public static function account(): RelationSegment
    {
        return new RelationSegment(Post::class, 'account', Account::class);
    }

    /** @return RelationSegment<Post, Comment> */
    public static function comments(): RelationSegment
    {
        return new RelationSegment(Post::class, 'comments', Comment::class);
    }
}

final class AccountRelations
{
    /** @return RelationSegment<Account, Post> */
    public static function posts(): RelationSegment
    {
        return new RelationSegment(Account::class, 'posts', Post::class);
    }
}
```

The relation name is still a string here, but it is written once, and the segment is verified against the model
at runtime (the method must exist, be public, return a `Relation`, and return the declared related model).

### 2. Build paths

The root model is passed explicitly; `then()` continues from the leaf of the path:

```php
use Breekacho0\RelationPaths\RelationPath;

$comments = RelationPath::from(Post::class, PostRelations::comments());   // RelationPath<Post, Comment>
$posts = RelationPath::from(Post::class, PostRelations::account())
    ->then(AccountRelations::posts());                                    // RelationPath<Post, Post>

$posts->toString(); // "account.posts"
```

`from()` and `then()` resolve the segment immediately and throw `InvalidRelationPath` if it does not match the model.

```php
RelationPath::from(Account::class, PostRelations::comments());
// PHPStan: Parameter #2 $first of static method RelationPath::from() expects never,
// RelationSegment<Post, Comment> given. (The segment's source, Post, is incompatible with the root, Account;
// "expects never" is how the conditional parameter type reports it.)

RelationPath::from(Post::class, PostRelations::account())->then(PostRelations::comments());
// PHPStan: the next segment must start at Account (the leaf of the path), not Post
```

### 3. Filter by a path

Add the `QueriesRelationPaths` trait to the model's custom query builder:

```php
use Breekacho0\RelationPaths\Concerns\QueriesRelationPaths;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * @template TModel of Post
 *
 * @extends Builder<TModel>
 */
final class PostQuery extends Builder
{
    /** @use QueriesRelationPaths<TModel> */
    use QueriesRelationPaths;
}

// in Post:
/**
 * @param  QueryBuilder  $query
 * @return PostQuery<static>
 */
public function newEloquentBuilder($query): PostQuery
{
    /** @var PostQuery<static> $builder */
    $builder = new PostQuery($query);

    return $builder;
}
```

```php
$path = RelationPath::from(Post::class, PostRelations::comments());

Post::query()->whereHasPath($path, fn (Builder $comments) => $comments->where('status', 'approved'));
// same SQL and bindings as whereHas('comments', ...)
```

`whereHasPath()` checks that the path's root is compatible with the builder's model and walks the whole chain on
the builder's actual model class before delegating to `whereHas()`. A path rooted at another model throws
`InvalidRelationPath` without touching the database.

### 4. Load a path with explicit columns

`RelationLoad` describes one eager load, optionally with a column list. `RelationLoads::compile()` turns loads
into the map accepted by `with()`:

```php
use Breekacho0\RelationPaths\RelationLoad;
use Breekacho0\RelationPaths\RelationLoads;

$query = Post::query()->select('id', 'account_id');

$with = RelationLoads::forModel(Post::class)->compile(
    $query,
    RelationLoad::of(RelationPath::from(Post::class, PostRelations::account()))->columns('id', 'name'),
    RelationLoad::of(RelationPath::from(Post::class, PostRelations::account())->then(AccountRelations::posts()))
        ->columns('id', 'account_id', 'title'),
);

$post = $query->with($with)->first();
```

Before SQL, `compile()` checks that each path belongs to the root model and that the keys needed to hydrate every
segment are present in the selected columns (the root `select`, the explicit `columns()` of each load, or the
relation's own `select`). A missing key throws `MissingRelationKey` instead of silently returning an empty
relation. `columns()` with no arguments means "no explicit restriction": the relation's own `select` applies, if
it has one.

## Supported relation types

| Relation | Path segments | Column restriction (`columns()`) |
|---|---|---|
| `BelongsTo`, `HasOne`, `HasMany` | yes | yes |
| `BelongsToMany` | yes | yes (columns are qualified with the related table; the pivot is still hydrated) |
| `MorphToMany` | yes | no: `UnsupportedRelationType` |
| `MorphTo` | no: `InvalidRelationPath` | no |

Key checks need to know the relation's keys, which only the supported types provide. `compile()` runs them (and
throws `UnsupportedRelationType` for any other type) whenever **either side** of a segment is restricted: the
parent side (the root query's `select()`, or the previous segment's columns) or the child side (`columns()` on the
load, or the relation's own `select`). If neither side is restricted no key check is made, so a `MorphToMany` load
without any `select` and without `columns()` is accepted. `whereHasPath()` makes no key checks.

Through relations (`HasOneThrough`, `HasManyThrough`) are not covered by tests; do not rely on them.

## Configuration

Publish the config file (optional):

```bash
php artisan vendor:publish --tag=relation-paths-config
```

| Key | Default | Meaning |
|---|---|---|
| `directories` | `[]` | Map of namespace prefix to a directory with `*Relations.php` classes, e.g. `'Acme\\Blog\\Relations\\' => 'src/Relations'`. Relative paths are resolved against `base_path()`. |
| `compiled` | `null` | Path of the compiled metadata file, absolute or relative to `base_path()`; `null` means `bootstrap/cache/relation-paths.php`. |

With no `directories` the package works in **live mode**: relation metadata is built on first use and memoized
for the lifetime of the process. The compiled file is not read and the optimize hook is not registered.

With `directories` configured, run:

```bash
php artisan relation-paths:cache    # compile the metadata file
php artisan relation-paths:clear    # remove it and reset the process memo
```

Both are also hooked into `php artisan optimize` and `php artisan optimize:clear`. Details, failure modes and
operational notes are in [docs/metadata-cache.md](docs/metadata-cache.md).

> The compiled file is **not** checked against your code at runtime. After changing a `*Relations` class or a
> model's relations, rebuild it (`relation-paths:cache`) or delete it (`relation-paths:clear`).

## Static analysis

The package itself is analysed with PHPStan at level `max` (Larastan 3). In your code, the generic types make
PHPStan reject:

- a path whose root model is incompatible with the segment's source model;
- a `then()` segment that does not start at the model the path currently ends at;
- a `whereHasPath()` / `RelationLoad` path whose root differs from the query's model.

Limitations (see [docs/relation-paths.md](docs/relation-paths.md#static-analysis-limits)):

- Loading a path rooted at a **parent** class on a **subclass** root is valid and accepted at runtime, but PHPStan
  from level 7 reports it as a false positive. Workaround: build the path from the subclass root (for example `BackendPost extends Post`), e.g.
  `RelationPath::from(BackendPost::class, PostRelations::account())`. The opposite direction (a subclass-only
  segment on a parent root) is rejected by the runtime before SQL.
- The relation name inside a segment factory is a string: a typo is caught by the runtime check, not by PHPStan.
- A `whereHas()` callback is typed as `Builder<covariant Model>`; the concrete builder class is not known statically.

## Documentation

- [Relation paths: segments, paths, loads, inheritance, errors](docs/relation-paths.md)
- [Relation metadata cache](docs/metadata-cache.md)
- [Design decisions](docs/decisions.md)
- [Notes for coding agents](AGENTS.md)

## Development

```bash
composer install
composer test      # PHPUnit; database tests use in-memory SQLite
composer analyse   # PHPStan, level max
composer format    # Pint
```

Docker is not required. Tests run on SQLite only; other database engines are not exercised in CI. CI runs the tests on PHP 8.3 and 8.4 against Laravel 11, 12 and 13, with both
`--prefer-lowest` and stable dependencies, plus a static job (PHPStan and Pint) on PHP 8.3 with Laravel 11.

## License

MIT, see [LICENSE](LICENSE).
