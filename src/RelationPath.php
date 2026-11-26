<?php

declare(strict_types=1);

namespace Breekacho0\RelationPaths;

use Illuminate\Database\Eloquent\Model;

/**
 * @template-covariant TRoot of Model
 * @template-covariant TLeaf of Model
 */
final readonly class RelationPath
{
    /**
     * @param  class-string<TRoot>  $rootModel
     * @param  class-string<Model>  $leafModel
     * @param  non-empty-list<RelationSegment<never, Model>>  $segments
     */
    private function __construct(private string $rootModel, private string $leafModel, private array $segments) {}

    /**
     * The exact root is taken only from the explicit class-string: the segment's source is contravariant
     * and cannot determine it. The conditional type rejects a segment whose source is
     * definitely incompatible with the root; applicability to the actual class is checked at runtime.
     *
     * @template TPathRoot of Model
     * @template TSegmentSource of Model
     * @template TPathLeaf of Model
     *
     * @param  class-string<TPathRoot>  $rootModel
     * @param  (TPathRoot is TSegmentSource ? RelationSegment<TSegmentSource, TPathLeaf> : never)  $first
     * @return RelationPath<TPathRoot, TPathLeaf>
     */
    public static function from(string $rootModel, RelationSegment $first): self
    {
        $leafModel = RelationResolver::shared()->resolve($first, new $rootModel);

        /** @var RelationPath<TPathRoot, TPathLeaf> $path */
        $path = new self($rootModel, $leafModel, [$first]);

        return $path;
    }

    /**
     * @template TNext of Model
     *
     * @param  RelationSegment<TLeaf, TNext>  $next
     * @return RelationPath<TRoot, TNext>
     */
    public function then(RelationSegment $next): self
    {
        $leafModel = RelationResolver::shared()->resolve($next, new $this->leafModel);

        /** @var RelationPath<TRoot, TNext> $path */
        $path = new self($this->rootModel, $leafModel, [...$this->segments, $next]);

        return $path;
    }

    /**
     * @return class-string<TRoot>
     */
    public function rootModel(): string
    {
        return $this->rootModel;
    }

    /**
     * @return non-empty-list<RelationSegment<never, Model>>
     */
    public function segments(): array
    {
        return $this->segments;
    }

    public function toString(): string
    {
        return implode('.', array_map(
            static fn (RelationSegment $segment): string => $segment->name(),
            $this->segments,
        ));
    }
}
