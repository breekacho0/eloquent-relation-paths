# Changelog

All notable changes to this project are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project adheres to
[Semantic Versioning](https://semver.org/).

## [0.2.0] - 2026-12-07

A segment is now a path, and `RelationPaths` is the one entry point for loads and filters.

### Added

- `RelationPaths` with `with()`, `whereHas()`, `orWhereHas()`, `whereDoesntHave()`, `has()`, `load()`,
  `loadModel()`, `loadMissing()` and `loadModelMissing()`.
- `RelationPathLike<TRoot, TLeaf>` and `RelationLoadable<TRoot>`. A segment, a path and a load implement them,
  so you can pass any of them to `RelationPaths`.
- `RelationSegment::then()`: a segment is a path with one step, so `PostRelations::account()->then(...)` needs
  no `RelationPath::from()`.
- `RelationLoads::compileColumns()`: compile loads without a query. `null` means all root columns, `[]` means
  none are known.
- `load()` groups models by class and connection object and checks keys against the attributes the group shares.
  All checks run before the first query.
- `loadMissing()` walks each path level by level and loads missing relations through `load()`. It checks that each
  path applies to the root classes before any SQL. Key errors can happen after the SQL of earlier paths or levels.
- A type-failure suite, `phpstan-failures.neon.dist`, which proves that wrong paths still fail PHPStan.
- PHP 8.5 in the CI matrix.

### Changed

- `RelationPath` and `RelationLoad` have a contravariant `TRoot`. A path rooted at `Post` is accepted for `Post`
  and its subclasses. `RelationPath::rootModel()` returns `class-string<Model>`.
- `RelationResolver::assertRoot()` and `assertPathApplies()` accept `RelationPathLike`.
- `QueriesRelationPaths::whereHasPath()` accepts any `RelationPathLike`, so you can pass a segment.
- `RelationLoads::compile()` accepts any `RelationLoadable`.

### Deprecated

- `RelationPath::from()`: use a segment and `then()`.
- `RelationLoads::compile()`: use `RelationPaths::with()` or `compileColumns()`.

## [0.1.0] - 2026-11-26

First release, extracted from a production Laravel application.

### Added

- `RelationSegment<TSource, TRelated>` and `RelationPath<TRoot, TLeaf>`: typed, immutable relation paths built with
  `RelationPath::from(Root::class, $segment)->then($segment)`.
- Runtime resolver that checks each segment against the actual model class before SQL
  (`InvalidRelationPath`).
- `RelationLoad` and `RelationLoads::compile()`: eager loads with explicit columns and a pre-SQL check of the keys
  needed for hydration (`MissingRelationKey`, `UnsupportedRelationType`) for `BelongsTo`, `HasOne`, `HasMany` and
  `BelongsToMany`.
- `QueriesRelationPaths` trait with `whereHasPath()` for custom Eloquent builders.
- Relation metadata cache: per-process memo plus an optional compiled file.
- `relation-paths:cache` and `relation-paths:clear` commands, hooked into `optimize` / `optimize:clear` when
  `relation-paths.directories` is configured.
- Config `relation-paths` (`directories`, `compiled`), publish tag `relation-paths-config`.
- Requires PHP ^8.3 and Laravel 11.27.1+, 12 or 13. Tested on PHP 8.3 and 8.4. PHPStan analysis at level max.

### Notes

- Public PHPDoc generics use `RelationSegment<never, Model>` in `RelationPath::segments()`,
  `RelationResolver::resolve()` / `meta()` and `RelationMetaCompiler::segmentsOf()` / `compile()`, because the
  segment's source is contravariant.

### Compatibility

- No changes are needed for Laravel 12 or 13.

[0.2.0]: https://github.com/breekacho0/eloquent-relation-paths/compare/v0.1.0...v0.2.0
[0.1.0]: https://github.com/breekacho0/eloquent-relation-paths/releases/tag/v0.1.0
