# Changelog

All notable changes to this project are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project adheres to
[Semantic Versioning](https://semver.org/).

## [0.1.0] - 2026-11-26

First release, extracted from a production Laravel application.

### Added

- `RelationSegment<TSource, TRelated>` and `RelationPath<TRoot, TLeaf>`: typed, immutable relation paths built with
  `RelationPath::from(Root::class, $segment)->then($segment)`.
- Runtime resolver that verifies each segment against the actual model class before SQL
  (`InvalidRelationPath`).
- `RelationLoad` and `RelationLoads::compile()`: eager loads with explicit columns and a pre-SQL check of the keys
  needed for hydration (`MissingRelationKey`, `UnsupportedRelationType`) for `BelongsTo`, `HasOne`, `HasMany` and
  `BelongsToMany`.
- `QueriesRelationPaths` trait with `whereHasPath()` for custom Eloquent builders.
- Relation metadata cache: per-process memo plus an optional compiled file.
- `relation-paths:cache` and `relation-paths:clear` commands, hooked into `optimize` / `optimize:clear` when
  `relation-paths.directories` is configured.
- Config `relation-paths` (`directories`, `compiled`), publish tag `relation-paths-config`.
- Requires PHP ^8.3 and Laravel 11.27.1+, 12 or 13; tested on PHP 8.3 and 8.4; PHPStan analysis at level max.

### Notes

- Public PHPDoc generics use `RelationSegment<never, Model>` in `RelationPath::segments()`,
  `RelationResolver::resolve()` / `meta()` and `RelationMetaCompiler::segmentsOf()` / `compile()`, because the
  segment's source is contravariant.

### Compatibility

- No changes are needed for Laravel 12 or 13.

[0.1.0]: https://github.com/breekacho0/eloquent-relation-paths/releases/tag/v0.1.0
