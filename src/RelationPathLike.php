<?php

declare(strict_types=1);

namespace Breekacho0\RelationPaths;

use Illuminate\Database\Eloquent\Model;

/**
 * A path that applies to TRoot and its subclasses and ends at TLeaf.
 * A segment is a one-step path.
 *
 * @template-contravariant TRoot of Model
 *
 * @template-covariant TLeaf of Model
 *
 * @extends RelationLoadable<TRoot>
 */
interface RelationPathLike extends RelationLoadable
{
    /**
     * The most general class the path is declared for. The path also applies to its subclasses.
     *
     * @return class-string<Model>
     */
    public function rootModel(): string;

    /**
     * @return non-empty-list<RelationSegment<never, Model>>
     */
    public function segments(): array;

    public function toString(): string;

    /**
     * @template TNext of Model
     *
     * @param  RelationSegment<TLeaf, TNext>  $next
     * @return RelationPath<TRoot, TNext>
     */
    public function then(RelationSegment $next): RelationPath;
}
