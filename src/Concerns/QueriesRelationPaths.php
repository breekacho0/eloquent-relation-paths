<?php

declare(strict_types=1);

namespace Breekacho0\RelationPaths\Concerns;

use Breekacho0\RelationPaths\RelationPathLike;
use Breekacho0\RelationPaths\RelationResolver;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @template TModel of Model
 *
 * @phpstan-require-extends Builder
 */
trait QueriesRelationPaths
{
    /**
     * @param  RelationPathLike<TModel, Model>  $path
     * @param  (Closure(Builder<covariant Model>): mixed)|null  $callback
     */
    public function whereHasPath(RelationPathLike $path, ?Closure $callback = null): static
    {
        RelationResolver::shared()->assertPathApplies($this->getModel()::class, $path);

        return $this->whereHas($path->toString(), $callback);
    }
}
