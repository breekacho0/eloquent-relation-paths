# Relation paths

## Segments

`RelationSegment<TSource, TRelated>` describes one relation: the model it is declared on, the method name and the
model it returns.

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

- `TSource` is contravariant, `TRelated` is covariant. The properties are private; the accessors are `source()`,
  `name()` and `related()`.
- Put one public static, parameterless factory per relation in a class whose name ends with `Relations`. Only such
  classes are discovered by `relation-paths:cache`.
- The related model is written twice (in the model's relation method and in the segment's `@return`). This
  duplication buys static checking of the whole chain; drift between the two is caught by the runtime check, and
  you can add a test that calls every factory (see "Testing your segments").

### Inheritance

A subclass's segment class contains only the relations the subclass overrides. Inherited relations keep using the
parent's segments, which are accepted at a subclass root because `TSource` is contravariant:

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

`RelationPath<TRoot, TLeaf>` is immutable; both parameters are covariant.

```php
$path = RelationPath::from(Post::class, PostRelations::account())   // RelationPath<Post, Account>
    ->then(AccountRelations::posts());                                // RelationPath<Post, Post>

$path->rootModel();  // Post::class
$path->segments();   // non-empty-list of segments
$path->toString();   // "account.posts"
```

`then()` returns a new path, so a prefix can be reused:

```php
$account = RelationPath::from(Post::class, PostRelations::account());
$accountPosts = $account->then(AccountRelations::posts());
```

The root is always given explicitly. It cannot be inferred from the first segment: the segment's source is
contravariant, so a segment declared for `Post` is also accepted for a `BackendPost` root, and the real root is
what you pass.

### What the runtime checks

`from()` and `then()` resolve the segment through `RelationResolver::shared()` and throw `InvalidRelationPath`
unless all of these hold:

1. The actual model class is the segment's declared source or a subclass of it.
2. The method exists on the model and is public.
3. It returns an Eloquent `Relation`, and not a `MorphTo`.
4. On the declared source class the relation's related model is exactly the declared `TRelated`; on a subclass it
   must be the declared model or its subclass.

These checks run on every call, including cache hits, but only against the cached metadata. The relation method
is not called again on a hit; see [metadata-cache.md](metadata-cache.md).

Relation methods are called once to build metadata, with `Relation::noConstraints()`. They must not run queries,
and the relation's type, related model, keys and own `select` must not depend on instance state, configuration,
locale or feature flags: the first resolved value is frozen for the lifetime of the process (or of the compiled
file).

## Filtering: `whereHasPath()`

The `QueriesRelationPaths` trait adds one method to a custom Eloquent builder:

```php
public function whereHasPath(RelationPath $path, ?Closure $callback = null): static
```

It verifies the root and walks the chain on the builder's actual model, then calls
`whereHas($path->toString(), $callback)`. It adds only a `WHERE EXISTS` clause. Inside a custom builder prefer
it to a string literal, because PHPStan does not check relation names there.

`$path->toString()` is a dot-notation string you may pass to any Laravel method that takes a relation name
(`with()`, `has()`, `withCount()`); only `whereHasPath()` and `RelationLoads::compile()` add the checks. A single
segment's name is available as `PostRelations::comments()->name()`.

## Loading: `RelationLoad` and `RelationLoads`

```php
RelationLoad::of($path);                       // no explicit restriction
RelationLoad::of($path)->columns('id', 'name'); // explicit columns of the leaf relation

RelationLoads::forModel(Post::class)->compile($query, ...$loads);
// array<string, Closure(Relation): mixed>, ready for $query->with(...)
```

`compile()` returns a map from the path string to a closure that applies `select()` to the relation (or does
nothing when no columns were given). Passing the map to `with()` is up to you.

Checks done before SQL:

- Every path's root must be compatible with the model passed to `forModel()` (`InvalidRelationPath` otherwise).
- Hydration keys must be selected, otherwise `MissingRelationKey` is thrown:
  - `BelongsTo`: the foreign key on the parent, the owner key on the related model;
  - `HasOne` / `HasMany`: the local key on the parent, the foreign key on the related model;
  - `BelongsToMany`: the parent key and the related key (columns are qualified with the related table).
- Any other relation type throws `UnsupportedRelationType`. These key checks run for a segment whenever either side
  is restricted: the parent side (the root query's `select()` or the previous segment's columns) or the child side
  (`columns()` or the relation's own `select`). With no restriction on either side nothing is checked.

### How columns are determined

For each segment of a path, the effective columns are, in order of precedence:

1. the explicit `columns()` of the `RelationLoad` for exactly that path (including `*`, which replaces the
   relation's own `select`);
2. the `select` declared inside the relation method;
3. otherwise "all columns".

This applies to intermediate segments too: `account.posts` is checked using the load declared for `account`, if any.
The parent side of the first segment uses the root query's `select`.

Column parsing rules: a table prefix is ignored, `x as y` counts as `y`, an empty list, `*` and `table.*` contain
every key, and a list made only of `DB::raw()` expressions is an unknown projection (a required key is then
reported missing). Known false positive: the table prefix is dropped, so `other.id` is counted as `id`, and a
joined table's column can satisfy the key check while the real key is absent, giving a silently empty relation.
An alias without `as` is not recognised, which is a safe failure (an error before SQL).

If neither the parent nor the child side has an explicit projection, no key check is needed and none is made.

## Exceptions

| Exception | When |
|---|---|
| `InvalidRelationPath` | wrong source, missing or non-relation method, unexpected related model, `MorphTo`, incompatible root |
| `MissingRelationKey` | a key needed to hydrate a segment is not in the selected columns |
| `UnsupportedRelationType` | a key check is needed (a restricted parent or child side) for a type that is not `BelongsTo`, `HasOne`, `HasMany` or `BelongsToMany` |

All extend `InvalidArgumentException`.

## Static analysis limits

PHPStan (with Larastan 3) checks the generic arguments, so a wrong root or a wrong next segment is rejected. The
reasons it cannot catch everything:

- A base class / subclass pair is "maybe" for PHPStan and is let through. The runtime rejects a subclass segment
  at a parent root, a subclass path at a parent root in `compile()`, and similar cases before SQL. Loading a
  path rooted at a parent class at a subclass root is valid and accepted at runtime, but PHPStan from level 7 reports it as a false positive ("maybe" types). Build the
  path from the subclass root instead: `RelationPath::from(BackendPost::class, PostRelations::account())`.
- A hand-written `@var` that narrows `RelationPath<Parent, X>` to `RelationPath<Child, X>` passes both PHPStan and
  the runtime root check; the guarantee comes from `from()`.
- A root given as `class-string<Model>` or `Model::class` is inferred as `Model`; an abstract class fails with a
  PHP `Error` on instantiation (before SQL, but not `InvalidRelationPath`).
- The relation name in a factory is a string; a typo is caught by the resolver, not by PHPStan.
- The `whereHas()` callback is typed `Builder<covariant Model>`.

## Testing your segments

A test that calls every segment factory and resolves it against the model catches drift between the segment and
the relation: the method exists, it is a relation, the related model matches.

```php
use Breekacho0\RelationPaths\RelationMetaCompiler;
use Breekacho0\RelationPaths\RelationResolver;

$classes = RelationMetaCompiler::discover(__DIR__.'/../src/Relations', 'Acme\\Blog\\Relations\\');

foreach (RelationMetaCompiler::segmentsOf($classes) as $label => $segment) {
    // throws InvalidRelationPath on drift
    (new RelationResolver)->resolve($segment, new ($segment->source()));
}
```

Such a test does **not** prove that the foreign/local keys are right (`belongsTo(Account::class, 'manager_id')`
instead of `account_id` passes the related-model check), nor access rules, extra constraints inside the relation or
business meaning. Cover hydration with separate database tests.

## Known limitations

- `MorphTo` is not supported.
- Key checks (and so column restriction) work only for `BelongsTo`, `HasOne`, `HasMany` and `BelongsToMany` (not
  `MorphToMany`). Through relations are not covered by tests.
- Key checks look at column names only; they do not know the actual database schema.
- Eloquent enables its lazy-loading guard only when more than one model is hydrated, so strict lazy loading does
  not catch a missing relation when a single row is read.
- Tests run on SQLite only; other database engines are not exercised in CI.
