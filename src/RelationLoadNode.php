<?php

declare(strict_types=1);

namespace Breekacho0\RelationPaths;

use Illuminate\Database\Eloquent\Model;

/**
 * A node of the path prefix tree for `RelationPaths::loadMissing()`.
 *
 * @internal
 */
final class RelationLoadNode
{
    /**
     * The load whose path equals the node prefix: it sets the explicit column list.
     *
     * @var RelationLoad<never>|null
     */
    public ?RelationLoad $load = null;

    /**
     * @var array<string, RelationLoadNode>
     */
    public array $children = [];

    /**
     * @param  list<RelationSegment<never, Model>>  $segments  Path prefix from the root, including this node
     */
    public function __construct(public readonly array $segments = []) {}

    /**
     * @param  RelationSegment<never, Model>  $segment
     */
    public function child(RelationSegment $segment): self
    {
        return $this->children[$segment->name()] ??= new self([...$this->segments, $segment]);
    }
}
