# Design decisions

Short records of why the package works the way it does. Each section covers one decision.

## Typed paths instead of strings

Static analysis sees only constant arguments at the call site. It misses lists returned from methods, `array $with`
parameters, `load()` / `loadMissing()` and anything inside a custom builder. A check of a real codebase found
4 of 7 relation-name typos that static analysis missed. We rejected passing strings around and "just being careful".

## Segment classes, not enums

We tried a backed enum with one case per relation first. All cases of one enum have the same type, so PHPStan
checked only the root. The runtime had to check whether neighboring segments fit together. Adding a
`relatedModel()` to each case gave no static benefit. Segments as typed values (`RelationSegment<TSource, TRelated>`)
let PHPStan check the entire chain. We accept that you declare the related model twice: in the relation method and in the
segment's `@return`. The resolver and a test over the segments catch drift.

`TSource` is contravariant, so a subclass can reuse the parent's segments without redeclaring them. The properties
are private, because otherwise PHPStan rejects the template variance (`generics.variance`).

## The root is explicit: `from(Root::class, $segment)`

Since 0.2, a segment is a path and its source is the root, so `from()` is deprecated. This section explains why the
root was explicit in 0.1.

A root inferred from the contravariant source would promise `class-string<Child>` while the runtime value is the
parent. We rejected combining `class-string<R>` with `RelationSegment<R, L>`, because PHPStan merges the inference
sources and lets an incompatibility through as "maybe". We use a conditional type instead:
`(R is S ? RelationSegment<S, L> : never)`. It rejects a segment whose source is definitely incompatible with the
root. [relation-paths.md](relation-paths.md#static-analysis-limits) lists the remaining "maybe" cases.

## Runtime resolver

- The resolver checks the source with `is_a` on the actual class before it consults the cache.
- The cache key is the actual class plus the relation name. We rejected keying by the declared base source or by
  the path string, because two subclasses could share an entry and hide an override.
- On the declared source the related model must match exactly. On a subclass, `is_a` is enough.
- The resolver rejects `MorphTo`, because there is no single related model to declare.
- Only metadata is cached, not the `Relation` object. A cache hit doesn't call the relation method again. This
  deliberately assumes a stable relation topology: type, related model, keys and own `select` don't depend on
  instance state.

## Overrides in subclasses

A subclass gets a separate segment method only for a relation it really overrides. Everything else keeps using the
parent's segments.

## Hydration keys are explicit

The package never appends columns to a `select`. A missing required key is an error before SQL
(`MissingRelationKey`), so a silently empty relation can't occur. A column list made only of raw expressions is an
unknown projection, not "all columns". A segment's effective columns are the explicit `RelationLoad` columns
(including `*`), then the relation's own `select`, then all columns. This holds for intermediate segments too.

## Guarantees: what is and is not checked

The resolver checks the source and the declared related model on every call, but on a cache hit it uses the
already-resolved metadata. Tests over segments catch drift between a declaration and its relation: the method
exists, it is a relation and the related model matches. They don't prove key correctness, access rules,
constraints inside the relation or completeness of the declarations.

## Metadata cache instead of building relations every time

Building a `Relation` object for every segment dominated the overhead of the pre-SQL checks, and the checks need
only a few facts about it. So the package keeps only `RelationMeta`, in a per-process memo, optionally backed by a
compiled PHP file that OPcache can hold in shared memory. We rejected a Laravel cache store or Redis: it would add
a network round-trip to read data that is static for the lifetime of a release.

## Compiled file without a runtime freshness check

Comparing a fingerprint on each request costs more than the file saves. You rebuild the file as part of a deploy
or `optimize`. A stale file is a documented operational concern, and the package doesn't try to detect it.
