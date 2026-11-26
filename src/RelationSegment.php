<?php

declare(strict_types=1);

namespace Breekacho0\RelationPaths;

use Illuminate\Database\Eloquent\Model;

/**
 * @template-contravariant TSource of Model
 *
 * @template-covariant TRelated of Model
 */
final readonly class RelationSegment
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
}
