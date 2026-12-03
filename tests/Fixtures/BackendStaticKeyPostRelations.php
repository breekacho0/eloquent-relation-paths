<?php

declare(strict_types=1);

namespace Breekacho0\RelationPaths\Tests\Fixtures;

use Breekacho0\RelationPaths\RelationSegment;

final class BackendStaticKeyPostRelations
{
    /**
     * @return RelationSegment<BackendStaticKeyPost, KeyAccount>
     */
    public static function account(): RelationSegment
    {
        return new RelationSegment(BackendStaticKeyPost::class, 'account', KeyAccount::class);
    }
}
