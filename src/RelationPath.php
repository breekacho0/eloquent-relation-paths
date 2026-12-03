<?php

declare(strict_types=1);

namespace Breekacho0\RelationPaths;

use Illuminate\Database\Eloquent\Model;

/**
 * TRoot is contravariant: RelationPath<Post, X> applies to Post and every subclass of Post.
 *
 * @template-contravariant TRoot of Model
 *
 * @template-covariant TLeaf of Model
 *
 * @implements RelationPathLike<TRoot, TLeaf>
 */
final readonly class RelationPath implements RelationPathLike
{
    /**
     * @param  class-string<Model>  $rootModel
     * @param  class-string<Model>  $leafModel
     * @param  non-empty-list<RelationSegment<never, Model>>  $segments
     */
    private function __construct(private string $rootModel, private string $leafModel, private array $segments) {}

    /**
     * The exact root is taken only from the explicit class-string: the segment's source is contravariant
     * and cannot determine it. The conditional type rejects a segment whose source is definitely
     * incompatible with the root; applicability to the actual class is checked at runtime.
     *
     * @template TPathRoot of Model
     * @template TSegmentSource of Model
     * @template TPathLeaf of Model
     *
     * @param  class-string<TPathRoot>  $rootModel
     * @param  (TPathRoot is TSegmentSource ? RelationSegment<TSegmentSource, TPathLeaf> : never)  $first
     * @return RelationPath<TPathRoot, TPathLeaf>
     *
     * @deprecated Use a segment or ->then() instead
     */
    public static function from(string $rootModel, RelationSegment $first): self
    {
        $leafModel = RelationResolver::shared()->resolve($first, new $rootModel);

        /** @var RelationPath<TPathRoot, TPathLeaf> $path */
        $path = new self($rootModel, $leafModel, [$first]);

        return $path;
    }

    /**
     * A segment as a one-step path rooted at the segment source.
     *
     * @internal Use a segment directly or ->then()
     *
     * @template TSegmentSource of Model
     * @template TSegmentRelated of Model
     *
     * @param  RelationSegment<TSegmentSource, TSegmentRelated>  $segment
     * @return RelationPath<TSegmentSource, TSegmentRelated>
     */
    public static function fromSegment(RelationSegment $segment): self
    {
        $rootModel = $segment->source();
        $leafModel = RelationResolver::shared()->resolve($segment, new $rootModel);

        /** @var RelationPath<TSegmentSource, TSegmentRelated> $path */
        $path = new self($rootModel, $leafModel, [$segment]);

        return $path;
    }

    /**
     * A path from ready segments, rooted at the source of the first one.
     *
     * Callers must pass a slice of an already validated path: the segments are not checked here.
     *
     * @internal Use a segment directly or ->then()
     *
     * @param  non-empty-list<RelationSegment<never, Model>>  $segments
     * @return RelationPath<Model, Model>
     */
    public static function fromSegments(array $segments): self
    {
        return new self($segments[0]->source(), $segments[array_key_last($segments)]->related(), $segments);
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
     * The most general class the path is declared for. The path also applies to its subclasses.
     *
     * @return class-string<Model>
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

    /**
     * @return RelationLoad<TRoot>
     */
    public function toLoad(): RelationLoad
    {
        return RelationLoad::of($this);
    }
}
