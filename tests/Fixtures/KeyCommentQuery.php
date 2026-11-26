<?php

declare(strict_types=1);

namespace Breekacho0\RelationPaths\Tests\Fixtures;

use Illuminate\Database\Eloquent\Builder;

/**
 * @extends Builder<KeyComment>
 */
final class KeyCommentQuery extends Builder
{
    public function status(string $status): static
    {
        return $this->where($this->qualifyColumn('status'), $status);
    }
}
