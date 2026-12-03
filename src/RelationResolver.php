<?php

declare(strict_types=1);

namespace Breekacho0\RelationPaths;

use Breekacho0\RelationPaths\Exceptions\InvalidRelationPath;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Relation;
use ReflectionMethod;

final readonly class RelationResolver
{
    private RelationMetaCache $cache;

    /**
     * With no argument it uses its own empty cache without a compiled file (isolation in tests).
     */
    public function __construct(?RelationMetaCache $cache = null)
    {
        $this->cache = $cache ?? new RelationMetaCache;
    }

    public static function shared(): self
    {
        /** @var self|null $resolver */
        static $resolver = null;

        return $resolver ??= new self(RelationMetaCache::shared());
    }

    /**
     * @param  RelationSegment<never, Model>  $segment
     * @return class-string<Model>
     */
    public function resolve(RelationSegment $segment, Model $source): string
    {
        return $this->verify($segment, $source::class);
    }

    /**
     * @param  class-string<Model>  $rootClass
     * @param  RelationPathLike<never, Model>  $path
     */
    public function assertRoot(string $rootClass, RelationPathLike $path): void
    {
        if (! is_a($rootClass, $path->rootModel(), true)) {
            throw InvalidRelationPath::incompatibleRoot($path->toString(), $path->rootModel(), $rootClass);
        }
    }

    /**
     * Checks the root and walks all segments starting from the actual root class.
     *
     * @param  class-string<Model>  $rootClass
     * @param  RelationPathLike<never, Model>  $path
     */
    public function assertPathApplies(string $rootClass, RelationPathLike $path): void
    {
        $this->assertRoot($rootClass, $path);

        $current = $rootClass;
        foreach ($path->segments() as $segment) {
            $current = $this->verify($segment, $current);
        }
    }

    /**
     * Relation metadata on the actual class, after the same check as `resolve()`.
     *
     * @param  RelationSegment<never, Model>  $segment
     * @param  class-string<Model>  $sourceClass
     */
    public function meta(RelationSegment $segment, string $sourceClass): RelationMeta
    {
        $this->verify($segment, $sourceClass);

        return $this->metaOf($segment, $sourceClass);
    }

    /**
     * Checks the source and the declared related model on every access, including a cache hit;
     * only the metadata is cached (it depends solely on the class and the name), the Relation is not stored.
     *
     * @param  RelationSegment<never, Model>  $segment
     * @param  class-string<Model>  $actualClass
     * @return class-string<Model>
     */
    private function verify(RelationSegment $segment, string $actualClass): string
    {
        $this->assertSource($segment, $actualClass);

        $declaredSource = $segment->source();
        $declaredRelated = $segment->related();
        $declaredActual = $this->metaOf($segment, $declaredSource)->related;

        if ($declaredActual !== $declaredRelated) {
            throw InvalidRelationPath::incompatibleRelated($segment->name(), $declaredSource, $declaredRelated, $declaredActual);
        }

        $actualRelated = $declaredActual;

        if ($actualClass !== $declaredSource) {
            $actualRelated = $this->metaOf($segment, $actualClass)->related;

            if (! is_a($actualRelated, $declaredRelated, true)) {
                throw InvalidRelationPath::incompatibleRelated($segment->name(), $actualClass, $declaredRelated, $actualRelated);
            }
        }

        return $actualRelated;
    }

    /**
     * @param  RelationSegment<never, Model>  $segment
     * @param  class-string<Model>  $actualClass
     */
    private function metaOf(RelationSegment $segment, string $actualClass): RelationMeta
    {
        return $this->cache->memoized($actualClass, $segment->name()) ?? $this->cache->get(
            $actualClass,
            $segment->name(),
            fn (): RelationMeta => RelationMeta::fromRelation($this->build($segment, $actualClass)),
        );
    }

    /**
     * @param  RelationSegment<never, Model>  $segment
     * @param  class-string<Model>  $actualClass
     */
    private function assertSource(RelationSegment $segment, string $actualClass): void
    {
        $declaredClass = $segment->source();

        if (! is_a($actualClass, $declaredClass, true)) {
            throw InvalidRelationPath::incompatibleSource($segment->name(), $actualClass, $declaredClass);
        }
    }

    /**
     * @param  RelationSegment<never, Model>  $segment
     * @param  class-string<Model>  $actualClass
     * @return Relation<Model, Model, mixed>
     */
    private function build(RelationSegment $segment, string $actualClass): Relation
    {
        $relationName = $segment->name();

        if (! method_exists($actualClass, $relationName) || ! (new ReflectionMethod($actualClass, $relationName))->isPublic()) {
            throw InvalidRelationPath::missingMethod($relationName, $actualClass);
        }

        $actualModel = new $actualClass;
        $relation = Relation::noConstraints(static fn (): mixed => $actualModel->{$relationName}());

        if (! $relation instanceof Relation) {
            throw InvalidRelationPath::notARelation($relationName, $actualClass);
        }

        if ($relation instanceof MorphTo) {
            throw InvalidRelationPath::polymorphic($relationName, $actualClass);
        }

        return $relation;
    }
}
