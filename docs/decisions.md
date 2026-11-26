# Design decisions

Short records of why the package works the way it does.

## Typed paths instead of strings

Static analysis sees only constant arguments at the call site. It misses lists returned from methods, `array $with`
parameters, `load()` / `loadMissing()` and anything inside a custom builder. A check of a real codebase found that
4 of 7 relation-name typos went unnoticed. Passing strings around and "just being careful" was rejected.

## Segment classes, not enums

A backed enum with one case per relation was tried first. All cases of one enum have the same type, so PHPStan
checked only the root and the compatibility of neighbouring segments was left to the runtime. Adding a
`relatedModel()` to each case gave no static benefit. Segments as typed values
(`RelationSegment<TSource, TRelated>`) let PHPStan check the entire chain. The duplication of the related model
(in the relation method and in the segment's `@return`) is accepted; drift is caught by the resolver and by a test
over the segments.

`TSource` is contravariant so that a subclass can reuse the parent's segments without redeclaring them. The
properties are private, otherwise the template variance is rejected (`generics.variance`).

## The root is explicit: `from(Root::class, $segment)`

A root inferred from the contravariant source would promise `class-string<Child>` while the runtime value is the
parent. A `class-string<R>` combined with `RelationSegment<R, L>` was rejected because PHPStan merges the inference
sources and lets incompatibility through as "maybe". The accepted form is a conditional type:
`(R is S ? RelationSegment<S, L> : never)`, which rejects a segment whose source is definitely incompatible with
the root. The residual "maybe" cases are listed in [relation-paths.md](relation-paths.md#static-analysis-limits).

## Runtime resolver

- The source is checked with `is_a` on the actual class before the cache is consulted.
- The cache is keyed by actual class plus relation name. Keying by the declared base source or by the path string
  was rejected: two subclasses could share an entry and hide an override.
- On the declared source the related model must match exactly; on a subclass `is_a` is enough.
- `MorphTo` is rejected: there is no single related model to declare.
- Only metadata is cached; the `Relation` object is not. On a cache hit the relation method is not called again.
  This is a deliberate assumption of a stable relation topology (type, related model, keys and own `select` do not
  depend on instance state).

## Overrides in subclasses

A subclass gets a separate segment method only for a relation it really overrides. Everything else continues to use
the parent's segments.

## Hydration keys are explicit

The package never appends columns to a `select`. A required key that is missing is an error before SQL
(`MissingRelationKey`), so a silently empty relation cannot occur. A column list made only of raw expressions is an
unknown projection, not "all columns". Effective columns of a segment are the explicit `RelationLoad` columns
(including `*`), then the relation's own `select`, then all columns; this holds for intermediate segments too.

## Guarantees: what is and is not checked

The resolver checks the source and the declared related model on every call, but on a cache hit it uses the
already-resolved metadata. Tests over segments catch drift of a declaration from the relation (method exists, it is
a relation, related model matches). They do not prove key correctness, access rules, constraints inside the
relation or completeness of the declarations.

## Metadata cache instead of building relations every time

Building a `Relation` object for every segment dominated the overhead of the pre-SQL checks, and the checks need
only a few facts about it. So only `RelationMeta` is kept: in a per-process memo, optionally backed by a compiled
PHP file that OPcache can hold in shared memory. A Laravel cache store or Redis was rejected: it would add a network
round-trip to read data that is static for the lifetime of a release.

## Compiled file without a runtime freshness check

Comparing a fingerprint on each request costs more than the file saves. The file is rebuilt as part of a deploy or
`optimize`, and a stale file is a documented operational concern, not something the package tries to detect.
