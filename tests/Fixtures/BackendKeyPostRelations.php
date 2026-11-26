<?php

declare(strict_types=1);

namespace Breekacho0\RelationPaths\Tests\Fixtures;

use Breekacho0\RelationPaths\RelationSegment;

final class BackendKeyPostRelations
{
    /**
     * @return RelationSegment<BackendKeyPost, KeyAccount>
     */
    public static function account(): RelationSegment
    {
        return new RelationSegment(BackendKeyPost::class, 'account', KeyAccount::class);
    }
}
