<?php

declare(strict_types=1);

namespace Breekacho0\RelationPaths;

use Illuminate\Database\Eloquent\Model;

/**
 * Anything that can be eager loaded from TRoot and its subclasses: a segment, a path or a load.
 *
 * @template-contravariant TRoot of Model
 */
interface RelationLoadable
{
    /**
     * @return RelationLoad<TRoot>
     */
    public function toLoad(): RelationLoad;
}
