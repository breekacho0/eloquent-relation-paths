<?php

declare(strict_types=1);

namespace Breekacho0\RelationPaths;

use Illuminate\Database\Eloquent\Model;

/**
 * @template-contravariant TSource of Model
 *
 * @template-covariant TRelated of Model
 *
 * @implements RelationPathLike<TSource, TRelated>
 */
final readonly class RelationSegment implements RelationPathLike
{
    /**
     * @param  class-string<TSource>  $source
     * @param  class-string<TRelated>  $related
     */
    public function __construct(
        private string $source,
        private string $name,
        private string $related,
    ) {}

    /**
     * @return class-string<Model>
     */
    public function source(): string
    {
        return $this->source;
    }

    public function name(): string
    {
        return $this->name;
    }

    /**
     * @return class-string<TRelated>
     */
    public function related(): string
    {
        return $this->related;
    }

    /**
     * @return class-string<Model>
     */
    public function rootModel(): string
    {
        return $this->source;
    }

    /**
     * @return non-empty-list<RelationSegment<never, Model>>
     */
    public function segments(): array
    {
        return [$this];
    }

    public function toString(): string
    {
        return $this->name;
    }

    /**
     * @template TNext of Model
     *
     * @param  RelationSegment<TRelated, TNext>  $next
     * @return RelationPath<TSource, TNext>
     */
    public function then(RelationSegment $next): RelationPath
    {
        return RelationPath::fromSegment($this)->then($next);
    }

    /**
     * @return RelationLoad<TSource>
     */
    public function toLoad(): RelationLoad
    {
        return RelationLoad::of($this);
    }
}
