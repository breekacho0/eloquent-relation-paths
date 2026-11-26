<?php

declare(strict_types=1);

namespace Breekacho0\RelationPaths\Tests\Fixtures;

use Breekacho0\RelationPaths\Concerns\QueriesRelationPaths;
use Illuminate\Database\Eloquent\Builder;

/**
 * @template TModel of KeyPost
 *
 * @extends Builder<TModel>
 */
final class KeyPostQuery extends Builder
{
    /** @use QueriesRelationPaths<TModel> */
    use QueriesRelationPaths;
}
