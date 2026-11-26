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

`RelationPath<TRoot, TLeaf>` is immutable, and both parameters are covariant.

```php
$path = RelationPath::from(Post::class, PostRelations::account())   // RelationPath<Post, Account>
    ->then(AccountRelations::posts());                                // RelationPath<Post, Post>

$path->rootModel();  // Post::class
$path->segments();   // non-empty-list of segments
$path->toString();   // "account.posts"
```

`then()` returns a new path, so you can reuse a prefix:

```php
$account = RelationPath::from(Post::class, PostRelations::account());
$accountPosts = $account->then(AccountRelations::posts());
```

You always pass the root explicitly. The package can't infer it from the first segment: the source is
contravariant, so a segment declared for `Post` also fits a `BackendPost` root, and only you know the real root.

### What the runtime checks

`from()` and `then()` resolve the segment through `RelationResolver::shared()`. They throw `InvalidRelationPath`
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

## Filtering: `whereHasPath()`

The `QueriesRelationPaths` trait adds one method to a custom Eloquent builder:

```php
public function whereHasPath(RelationPath $path, ?Closure $callback = null): static
```

It checks the root and walks the chain on the builder's actual model. Then it calls
`whereHas($path->toString(), $callback)`, which adds only a `WHERE EXISTS` clause. In a custom builder, we
recommend it over a string literal, because PHPStan doesn't check relation names there.

`$path->toString()` returns a dot-notation string. You can pass it to any Laravel method that takes a relation
name (`with()`, `has()`, `withCount()`), but only `whereHasPath()` and `RelationLoads::compile()` add the checks.
A single segment's name is `PostRelations::comments()->name()`.

## Loading: `RelationLoad` and `RelationLoads`

```php
RelationLoad::of($path);                       // no explicit restriction
RelationLoad::of($path)->columns('id', 'name'); // explicit columns of the leaf relation

RelationLoads::forModel(Post::class)->compile($query, ...$loads);
// array<string, Closure(Relation): mixed>, ready for $query->with(...)
```

`compile()` returns a map from the path string to a closure that applies `select()` to the relation, or does
nothing when you gave no columns. You pass the map to `with()` yourself. Before SQL, `compile()` checks:

- Every path's root must fit the model passed to `forModel()`, or `InvalidRelationPath` is thrown.
- The selected columns must include the hydration keys, or `MissingRelationKey` is thrown:
  - `BelongsTo`: the foreign key on the parent, the owner key on the related model;
  - `HasOne` / `HasMany`: the local key on the parent, the foreign key on the related model;
  - `BelongsToMany`: the parent key and the related key (columns are qualified with the related table).
- Any other relation type throws `UnsupportedRelationType`. The key checks run for a segment whenever either side
  is restricted. The parent side is restricted by the root query's `select()` or the previous segment's columns.
  The child side is restricted by `columns()` or the relation's own `select`. With no restriction on either side,
  nothing is checked.

### How columns are determined

A segment's effective columns come from the first of these that applies:

1. the explicit `columns()` of the `RelationLoad` for exactly that path, including `*`, which replaces the
   relation's own `select`;
2. the `select` declared inside the relation method;
3. otherwise "all columns".

This applies to intermediate segments too: `account.posts` is checked using the load declared for `account`, if
any. The parent side of the first segment uses the root query's `select`.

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

- PHPStan treats a base class and subclass pair as "maybe" and lets it through. Before SQL, the runtime rejects a
  subclass segment at a parent root, a subclass path at a parent root in `compile()`, and similar cases. Loading
  a path rooted at a parent class at a subclass root is valid and works at runtime, but PHPStan from level 7
  reports a false positive because of the "maybe" types. Build the path from the subclass root instead:
  `RelationPath::from(BackendPost::class, PostRelations::account())`.
- A hand-written `@var` that narrows `RelationPath<Parent, X>` to `RelationPath<Child, X>` passes both PHPStan and
  the runtime root check. The guarantee comes from `from()`.
- PHPStan infers a root given as `class-string<Model>` or `Model::class` as `Model`. An abstract class fails with
  a PHP `Error` on instantiation, before SQL but not as `InvalidRelationPath`.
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
