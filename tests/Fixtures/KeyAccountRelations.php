<?php

declare(strict_types=1);

namespace Breekacho0\RelationPaths\Tests\Fixtures;

use Breekacho0\RelationPaths\RelationSegment;

final class KeyAccountRelations
{
    /**
     * @return RelationSegment<KeyAccount, KeyPost>
     */
    public static function posts(): RelationSegment
    {
        return new RelationSegment(KeyAccount::class, 'posts', KeyPost::class);
    }
}
