# Relation paths

## Segments

`RelationSegment<TSource, TRelated>` describes one relation: the declaring model, the method name and the
related model.

```php
final class PostRelations
{
    /** @return RelationSegment<Post, Account> */
    public static function account(): RelationSegment
    {
        return new RelationSegment(Post::class, 'account', Account::class);
    }
}
```

- `TSource` is contravariant and `TRelated` is covariant. The properties are private. Read them with `source()`,
  `name()` and `related()`.
- Put one public static, parameterless factory per relation in a class named `*Relations`.
  `relation-paths:cache` discovers only such classes.
- You write the related model twice: in the model's relation method and in the segment's `@return`. The
  duplication buys static checking of the whole chain. The runtime check catches drift between the two, and so
  can a test that calls every factory (see "Testing your segments").

### Inheritance

A subclass's segment class contains only the relations the subclass overrides. Inherited relations keep using the
parent's segments. A subclass root accepts them because `TSource` is contravariant:

```php
final class BackendPostRelations
{
    /** @return RelationSegment<BackendPost, Account> */
    public static function account(): RelationSegment // overridden relation only
    {
        return new RelationSegment(BackendPost::class, 'account', Account::class);
    }
}
```

## Paths

A segment is a path with one step. `then()` adds the next step and returns a new path. `RelationPath<TRoot, TLeaf>`
is immutable. `TRoot` is contravariant and `TLeaf` is covariant.

```php
$path = PostRelations::account()->then(AccountRelations::posts());   // RelationPath<Post, Post>

$path->rootModel();  // Post::class
$path->segments();   // non-empty-list of segments
$path->toString();   // "account.posts"
```

You can reuse a prefix:

```php
$account = PostRelations::account();
$accountPosts = $account->then(AccountRelations::posts());
```

The root is the source of the first segment. A path rooted at `Post` also applies to every subclass of `Post`.

Segments, paths and loads share two interfaces. `RelationPathLike<TRoot, TLeaf>` is a segment or a path.
`RelationLoadable<TRoot>` is anything you can load: a segment, a path or a `RelationLoad`.

### What the runtime checks

`then()` resolves the segment through `RelationResolver::shared()`. It throws `InvalidRelationPath`
unless all of these hold:

1. The actual model class is the segment's declared source or a subclass of it.
2. The method exists on the model and is public.
3. It returns an Eloquent `Relation`, and not a `MorphTo`.
4. On the declared source class, the relation's related model is exactly the declared `TRelated`. On a subclass,
   it must be the declared model or a subclass of it.

These checks run on every call, including cache hits, but only against the cached metadata. A cache hit doesn't
call the relation method again; see [metadata-cache.md](metadata-cache.md).

The package calls each relation method once, with `Relation::noConstraints()`, to build metadata. The method must
not run queries. The relation's type, related model, keys and own `select` must not depend on instance state,
configuration, locale or feature flags. The first resolved value stays frozen for the process or compiled file.

## Filtering

`RelationPaths` filters any Eloquent builder. Each method checks the root and walks the chain on the builder's
actual model, then calls the Laravel method with `$path->toString()`:

```php
RelationPaths::whereHas($query, $path, $callback);
RelationPaths::orWhereHas($query, $path, $callback);
RelationPaths::whereDoesntHave($query, $path, $callback);
RelationPaths::has($query, $path, '>=', 2);
```

The SQL and bindings equal the Laravel call with the same string. A path rooted at another model throws
`InvalidRelationPath`.

The `QueriesRelationPaths` trait adds `whereHasPath(RelationPathLike $path, ?Closure $callback = null): static`
to a custom builder. It does the same as `RelationPaths::whereHas()`.

`$path->toString()` returns a dot-notation string. You can pass it to any Laravel method that takes a relation
name (`withCount()`, for example), but only `RelationPaths` and `whereHasPath()` add the checks.
A single segment's name is `PostRelations::comments()->name()`.

## Loading

`RelationLoad::of($path)` describes one eager load. `->columns('id', 'name')` restricts the columns of the leaf
relation. Without it, no explicit restriction applies.

```php
RelationPaths::with($query, ...$loads);
```

`with()` takes segments, paths and loads in any mix. It reads the root columns from the query's `select()`.

To load onto models you already have:

```php
RelationPaths::load($models, ...$loads);          // Eloquent collection
RelationPaths::loadModel($model, ...$loads);
RelationPaths::loadMissing($models, ...$loads);
RelationPaths::loadModelMissing($model, ...$loads);
```

The root comes from the models. Each call returns what you passed in.

- `load()` groups models by class and connection object (`getName()` drops `::read` and `::write`). A group's key
  check uses the attributes every model in it has, so models with different columns still load in one query per
  relation. It checks every group, and only then runs SQL. A failed check leaves the collection untouched. An SQL
  error in the second pass does not.
- `loadMissing()` walks each path level by level, like Laravel's `loadMissing()`. It loads only what is absent.
  If `account` is loaded, `account.posts` loads just `posts` and keeps the same `account` objects. Before any
  SQL it checks that every path applies to every root class, even when the relation is already loaded.
- In `loadMissing()`, a model without the relation goes through `load()` for that level, so it gets the key check
  there. A model that already has the relation skips it. A key error can happen after the SQL of earlier paths
  or levels. This is accepted.
- Explicit columns of a load apply to the segment where its path ends, on any path. The order of arguments
  doesn't matter for paths that share a prefix.

### Compile without a query

`RelationLoads::forModel(Post::class)->compileColumns($rootColumns, ...$loads)` returns a map from the path string
to a closure that applies `select()` to the relation. You pass the map to `with()` or `load()` yourself. Use it
when another layer runs the query. `$rootColumns` is:

- `null`: all root columns (`select *`). Only the root-side key isn't checked.
- `[]`: no root columns are known, so a segment that needs a root key fails.
- a list of names, for example `['id', 'account_id']`.

### What is checked before SQL

- Every path's root must fit the model, or `InvalidRelationPath` is thrown.
- The selected columns must include the hydration keys, or `MissingRelationKey` is thrown:
  - `BelongsTo`: the foreign key on the parent, the owner key on the related model;
  - `HasOne` / `HasMany`: the local key on the parent, the foreign key on the related model;
  - `BelongsToMany`: the parent key and the related key (columns are qualified with the related table).
- Any other relation type throws `UnsupportedRelationType`. The key checks run for a segment whenever either side
  is restricted. The parent side is restricted by the root columns or the previous segment's columns.
  The child side is restricted by `columns()` or the relation's own `select`. With no restriction on either side,
  nothing is checked.

### Deprecated

`RelationPath::from(Root::class, $segment)` and `RelationLoads::forModel()->compile($query, ...)` still work. Use a
segment with `then()`, and `RelationPaths::with()` or `compileColumns()`.

### How columns are determined

A segment's effective columns come from the first of these that applies:

1. the explicit `columns()` of the `RelationLoad` for exactly that path, including `*`, which replaces the
   relation's own `select`;
2. the `select` declared inside the relation method;
3. otherwise "all columns".

This applies to intermediate segments too: `account.posts` is checked using the load declared for `account`, if
any. The parent side of the first segment uses the root columns.

Column parsing rules:

- A table prefix is ignored, and `x as y` counts as `y`.
- An empty list, `*` and `table.*` contain every key.
- A list made only of `DB::raw()` expressions is an unknown projection, so a required key is reported missing.
- An alias without `as` isn't recognized, which fails safely with an error before SQL.

Known false positive: the parser drops the table prefix, so `other.id` counts as `id`. A joined table's column
can satisfy the key check while the real key is absent, giving a silently empty relation.

If neither the parent nor the child side has an explicit projection, no key check is needed and none is made.

## Exceptions

All three exceptions extend `InvalidArgumentException`.

| Exception | When |
|---|---|
| `InvalidRelationPath` | wrong source, missing or non-relation method, unexpected related model, `MorphTo`, incompatible root |
| `MissingRelationKey` | a key needed to hydrate a segment is not in the selected columns |
| `UnsupportedRelationType` | a key check is needed (a restricted parent or child side) for a type that is not `BelongsTo`, `HasOne`, `HasMany` or `BelongsToMany` |

## Static analysis limits

PHPStan (with Larastan 3) checks the generic arguments, so it rejects a wrong root or a wrong next segment. It
can't catch everything:

- `TRoot` is contravariant, so a path rooted at a parent class applies to its subclasses, and PHPStan accepts it.
  PHPStan rejects the opposite direction. The runtime also rejects a subclass-only segment at a parent root before
  SQL, for example when the root is only known as `Model`.
- PHPStan infers a root given as `class-string<Model>` or `Model::class` as `Model`. An abstract class fails with
  a PHP `Error` on instantiation, before SQL but not as `InvalidRelationPath`.
- `RelationPaths::loadModel()` infers its root from the model and the loads together. PHPStan before 2.4.0
  rejects one call with arguments of different roots, a parent root and a subclass-only root. This is a false
  positive, and PHPStan 2.4.0 accepts the call. On an older version, wrap every argument in `RelationLoad::of()`
  in that call. Don't split it: a second call rereads the relations the calls share.
- The relation name in a factory is a string. The resolver catches a typo there, not PHPStan.
- The `whereHas()` callback is typed `Builder<covariant Model>`.

## Testing your segments

A test that calls every segment factory and resolves it against the model catches drift between the segment and
the relation: the method exists, it is a relation and the related model matches.

```php
use Breekacho0\RelationPaths\RelationMetaCompiler;
use Breekacho0\RelationPaths\RelationResolver;

$classes = RelationMetaCompiler::discover(__DIR__.'/../src/Relations', 'Acme\\Blog\\Relations\\');

foreach (RelationMetaCompiler::segmentsOf($classes) as $label => $segment) {
    // throws InvalidRelationPath on drift
    (new RelationResolver)->resolve($segment, new ($segment->source()));
}
```

Such a test does **not** prove that the foreign and local keys are right: `belongsTo(Account::class, 'manager_id')`
instead of `account_id` passes the related-model check. It doesn't prove access rules, extra constraints inside
the relation or business meaning either. Cover hydration with separate database tests.

## Known limitations

- `MorphTo` is not supported.
- Key checks, and so column restriction, work only for `BelongsTo`, `HasOne`, `HasMany` and `BelongsToMany`, not
  `MorphToMany`. Tests don't cover through relations.
- Key checks look at column names only. They don't know the database schema.
- Eloquent enables its lazy-loading guard only when it hydrates more than one model, so strict lazy loading
  doesn't catch a missing relation when you read a single row.
- Tests run on SQLite only, and CI doesn't exercise other database engines.
