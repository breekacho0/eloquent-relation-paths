# Agent instructions

Guidance for coding agents (and humans) working on or with `breekacho0/eloquent-relation-paths`.
`breekacho0/eloquent-repository` builds on this package; repository-level concerns (criteria, sorting,
projection, writes) belong there, not here.

## Using the package

- Describe each relation with a `RelationSegment<TSource, TRelated>` factory: one public static, parameterless
  method per relation, in a class named `*Relations`. Do not pass relation names as string literals where a path
  can be used.
- Build paths with `RelationPath::from(Root::class, $segment)->then($next)`. The root is always explicit.
- In a custom Eloquent builder, filter with `whereHasPath()` (trait `QueriesRelationPaths`), not `whereHas('name')`.
- Pass `RelationPath` values (or `list<RelationPath<Root, Model>>`) between layers unchanged; do not rebuild them
  from strings.
- Restrict columns with `RelationLoad::of($path)->columns(...)` and `RelationLoads::forModel(Root::class)->compile(...)`.
  The package never adds columns for you: select the hydration keys explicitly.
- A subclass's `*Relations` class declares only the relations the subclass overrides.
- `MorphTo` is unsupported. Key checks (needed whenever a root `select`, `columns()` or a relation `select` restricts columns) support only
  `BelongsTo`, `HasOne`, `HasMany`, `BelongsToMany`; other types throw `UnsupportedRelationType`.
- Relation methods must build without queries, and their type, related model, keys and `select` must be
  stable for the lifetime of the process.
- With `relation-paths.directories` configured, rebuild the compiled file (`relation-paths:cache`) after changing
  `*Relations` classes or model relations; it is not checked for freshness at runtime. Never edit it by hand.

## Working on the package

```bash
composer test      # PHPUnit; database tests use in-memory SQLite
composer analyse   # PHPStan level max
composer format    # Pint
```

Run all three before finishing; CI runs the tests on PHP 8.3/8.4 with Laravel 11/12/13 (lowest and stable) and
PHPStan + Pint on PHP 8.3 with Laravel 11. Docker is not needed.

Layout:

- `src/RelationSegment.php`, `src/RelationPath.php`: the typed values.
- `src/RelationResolver.php`: runtime verification; `src/RelationMeta.php`, `src/RelationMetaCache.php`: metadata
  and its memo/compiled file; `src/RelationMetaCompiler.php`: discovery and compilation.
- `src/RelationLoad.php`, `src/RelationLoads.php`, `src/Support/ColumnList.php`: column restriction and key checks.
- `src/Concerns/QueriesRelationPaths.php`: `whereHasPath()`.
- `src/Console/`, `src/RelationPathsServiceProvider.php`, `config/relation-paths.php`: commands and wiring.
- `tests/Fixtures/`: `KeyPost`, `KeyComment`, `KeyAccount` and their `*Relations` classes, the reference usage.

Rules:

- Keep generics accurate: PHPStan at level max is part of the contract. Do not loosen a generic or add an ignore
  to make a call site pass. The deliberate exceptions are marked with a reason in the tests.
- The segment's `TSource` is contravariant and `TRelated`/`TRoot`/`TLeaf` are covariant; public signatures use
  `RelationSegment<never, Model>` where the source is irrelevant.
- The cache key is "actual class + relation name". Do not key by declared source or path string.
- Do not cache `Relation` objects; only `RelationMeta`.
- A corrupted compiled file must fail loudly with the hint to run `relation-paths:clear` then
  `relation-paths:cache`; a stale one is not detected at runtime (rebuild after changing relation classes, see
  `docs/metadata-cache.md#staleness`); a missing file means live fallback.
- Tests that need a database use in-memory SQLite (`tests/Database/`); keep fixtures small.
- Update `CHANGELOG.md` and the docs in `docs/` when behaviour changes.
- Commit messages follow Conventional Commits.
