# Eloquent Relation Paths

[![tests](https://github.com/breekacho0/eloquent-relation-paths/actions/workflows/tests.yml/badge.svg)](https://github.com/breekacho0/eloquent-relation-paths/actions/workflows/tests.yml)
[![static](https://github.com/breekacho0/eloquent-relation-paths/actions/workflows/static.yml/badge.svg)](https://github.com/breekacho0/eloquent-relation-paths/actions/workflows/static.yml)
[![license: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)

Typed relation paths for Eloquent that PHPStan can check.

## The problem

Eloquent names relations with strings: `with('account.profile')`, `whereHas('comments')`, `load('author')`.
Static analysis can't see a typo, a renamed relation or a path that starts from the wrong model once the string
isn't a literal at the call site. That covers a list returned from a method, an `array $with` parameter,
`load()` / `loadMissing()` and anything inside a custom query builder. The mistake fails at runtime or, worse,
silently loads nothing.

## The solution

You describe each relation once with a typed value, a **segment**: `RelationSegment<TSource, TRelated>`.
You chain segments into a **path**: `RelationPath<TRoot, TLeaf>`. Paths are plain objects. You can pass them
between layers, store them in constants and let PHPStan check them like any other typed value. At runtime the
package checks every segment against the real model before it builds any SQL.

- PHPStan rejects a path with the wrong root model, or a segment that doesn't start where the previous one ended.
- `RelationPaths` is the one entry point. It loads, filters and checks paths against the real relations before SQL.
- A segment is also a path with one step, so you can pass it where a path is expected.
- `RelationLoad` describes an eager load with optional columns. `RelationPaths` checks that the keys needed to hydrate it are selected.
- The package caches relation metadata per process. You can also compile it into a file for production.

The package was extracted from a production Laravel application. `breekacho0/eloquent-repository` builds on this package.

## Requirements

- PHP ^8.3
- Laravel 11.27.1 or later (`ServiceProvider::optimizes()` is required), 12 or 13

The service provider is auto-discovered.

## Installation

The package isn't on Packagist yet. Add a `vcs` repository to your `composer.json`. The `no-api` option makes Composer clone with git, because the
GitHub API rate-limits anonymous requests.

```json
{
    "repositories": [
        {"type": "vcs", "url": "https://github.com/breekacho0/eloquent-relation-paths", "no-api": true}
    ]
}
```

```bash
composer require breekacho0/eloquent-relation-paths:^0.2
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

Write one class per source model, with one public static method without parameters per relation. The class name
must end with `Relations`, because the compiled cache relies on it. The package treats every public static method
of such a class as a segment factory, so don't add other public static helpers to it.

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

The relation name is still a string, but you write it once. At runtime the package checks the segment against
the model: the method must exist, be public, return a `Relation` and return the declared related model.

### 2. Build paths

A segment is already a path with one step. Call `then()` to continue from its leaf:

```php
$comments = PostRelations::comments();                           // RelationSegment<Post, Comment>
$posts = PostRelations::account()->then(AccountRelations::posts()); // RelationPath<Post, Post>

$posts->toString(); // "account.posts"
```

The root of a path is the source of its first segment. `then()` resolves the next segment immediately and throws
`InvalidRelationPath` if it doesn't match the model.

```php
PostRelations::account()->then(PostRelations::comments());
// PHPStan: the next segment must start at Account (the leaf of the path), not Post
```

`RelationPath::from(Post::class, $segment)` still works but is deprecated. Use the segment itself.

### 3. Filter by a path

`RelationPaths` filters any Eloquent builder by a path. It checks the path before it calls Laravel:

```php
use Breekacho0\RelationPaths\RelationPaths;

RelationPaths::whereHas(Post::query(), PostRelations::comments(), fn (Builder $comments) => $comments->where('status', 'approved'));
// same SQL and bindings as whereHas('comments', ...)

RelationPaths::orWhereHas($query, $path);
RelationPaths::whereDoesntHave($query, $path);
RelationPaths::has($query, $path, '>=', 2);
```

A path rooted at another model fails PHPStan, and throws `InvalidRelationPath` at runtime before any SQL.

If you prefer a method on the builder, add the `QueriesRelationPaths` trait to the model's custom query builder:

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
Post::query()->whereHasPath(PostRelations::comments(), fn (Builder $comments) => $comments->where('status', 'approved'));
// same SQL and bindings as whereHas('comments', ...)
```

`whereHasPath()` checks that the path's root fits the builder's model. It walks the whole chain on the builder's
actual model class, then delegates to `whereHas()`. A path rooted at another model throws `InvalidRelationPath`
without touching the database.

### 4. Load a path with explicit columns

`RelationLoad` describes one eager load, optionally with a column list. Pass segments, paths and loads to
`RelationPaths::with()` in any mix:

```php
use Breekacho0\RelationPaths\RelationLoad;

$post = RelationPaths::with(
    Post::query()->select('id', 'account_id'),
    RelationLoad::of(PostRelations::account())->columns('id', 'name'),
    RelationLoad::of(PostRelations::account()->then(AccountRelations::posts()))->columns('id', 'account_id', 'title'),
    PostRelations::comments(),
)->first();
```

Before SQL, `with()` checks that each path belongs to the query's model. It also checks that the selected columns
contain the keys needed to hydrate every segment. The selected columns come from the root `select`, the explicit
`columns()` of each load or the relation's own `select`. A missing key throws `MissingRelationKey` instead of
silently returning an empty relation. `columns()` with no arguments means "no explicit restriction". The
relation's own `select` then applies, if it has one.

### 5. Load onto models you already have

`load()` and `loadMissing()` take a collection. `loadModel()` and `loadModelMissing()` take one model. The root
comes from the models, so you don't name it:

```php
RelationPaths::load($posts, PostRelations::account(), PostRelations::comments());
RelationPaths::loadMissing($posts, PostRelations::account()->then(AccountRelations::posts()));
```

- `load()` groups models by class and connection object (`getName()` drops `::read` and `::write`). A group's key
  check uses the attributes all its models share, so models with different columns still load in one query per
  relation. Every group is checked before the first query runs. If a check fails, the collection is untouched.
- `loadMissing()` loads only what is absent, level by level, like Laravel's `loadMissing()`. If `account` is
  already loaded, `account.posts` loads just `posts` and keeps the same `account` objects. It checks that each
  path applies to the root classes before any SQL. Key errors can happen after the SQL of earlier paths or
  levels. The order of the arguments doesn't matter for paths that share a prefix.
- Each call returns the collection or model you passed in.

### Upgrading from 0.1

The old entry points still work and are marked `@deprecated`: `RelationPath::from()` and
`RelationLoads::forModel()->compile()`. Replace them with a segment (or `->then()`) and `RelationPaths::with()`.

## Supported relation types

| Relation | Path segments | Column restriction (`columns()`) |
|---|---|---|
| `BelongsTo`, `HasOne`, `HasMany` | yes | yes |
| `BelongsToMany` | yes | yes (columns are qualified with the related table; the pivot is still hydrated) |
| `MorphToMany` | yes | no: `UnsupportedRelationType` |
| `MorphTo` | no: `InvalidRelationPath` | no |

Key checks need the relation's keys, and only the supported types provide them. When **either side** of a
segment is restricted, `RelationPaths` runs the checks. For any other type it then throws `UnsupportedRelationType`.
The parent side is restricted by the root query's `select()` or the previous segment's columns. The child side is
restricted by `columns()` on the load or the relation's own `select`. If neither side is restricted, `RelationPaths`
makes no key check. A `MorphToMany` load without any `select` and without `columns()` is therefore accepted.
`whereHasPath()` makes no key checks.

Tests don't cover through relations (`HasOneThrough`, `HasManyThrough`), so don't rely on them.

## Configuration

Publish the config file if you need it:

```bash
php artisan vendor:publish --tag=relation-paths-config
```

| Key | Default | Meaning |
|---|---|---|
| `directories` | `[]` | Map of namespace prefix to a directory with `*Relations.php` classes, for example `'Acme\\Blog\\Relations\\' => 'src/Relations'`. Relative paths resolve against `base_path()`. |
| `compiled` | `null` | Path of the compiled metadata file, absolute or relative to `base_path()`. `null` means `bootstrap/cache/relation-paths.php`. |

With no `directories`, the package runs in **live mode**. It builds relation metadata on first use and memoizes it
for the lifetime of the process. It doesn't read the compiled file or register the optimize hook.

With `directories` configured, run:

```bash
php artisan relation-paths:cache    # compile the metadata file
php artisan relation-paths:clear    # remove it and reset the process memo
```

Both commands also run from `php artisan optimize` and `php artisan optimize:clear`. See
[docs/metadata-cache.md](docs/metadata-cache.md) for details, failure modes and operational notes.

> The package does **not** check the compiled file against your code at runtime. After you change a `*Relations`
> class or a model's relations, rebuild the file (`relation-paths:cache`) or delete it (`relation-paths:clear`).

## Static analysis

The package passes PHPStan at level `max` (Larastan 3). In your code, the generic types make PHPStan reject:

- a path whose root model doesn't fit the segment's source model;
- a `then()` segment that doesn't start at the model the path currently ends at;
- a `RelationPaths` call with a path whose root differs from the model of the query or the collection.

The limitations below are explained in [docs/relation-paths.md](docs/relation-paths.md#static-analysis-limits):

- `TRoot` is contravariant. A path rooted at `Post` is accepted for `Post` and for every subclass, such as
  `BackendPost`. PHPStan rejects the opposite direction, a subclass-only segment on a parent query, and the runtime
  rejects it before SQL.
- `RelationPaths::loadModel()` infers its root from the model and the loads together. If one call mixes loads with
  different roots, a parent root and a subclass-only root, PHPStan before 2.4.0 reports a false positive. PHPStan
  2.4.0 accepts the call. On an older version, wrap every argument in `RelationLoad::of()` to avoid it. Don't split
  the call: a second call rereads the relations the calls share.
- The relation name inside a segment factory is a string. The runtime check catches a typo there, not PHPStan.
- A `whereHas()` callback is typed as `Builder<covariant Model>`, so PHPStan doesn't know the concrete builder class.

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
vendor/bin/phpstan analyse -c phpstan-failures.neon.dist   # checks that wrong usages still fail
composer format    # Pint
```

You don't need Docker. Tests run on SQLite only, and CI doesn't exercise other database engines. CI runs the tests
on PHP 8.3, 8.4 and 8.5 against Laravel 11, 12 and 13, with both `--prefer-lowest` and stable dependencies. A static
job (PHPStan and Pint) runs on PHP 8.3 with Laravel 11.

## License

MIT, see [LICENSE](LICENSE).
