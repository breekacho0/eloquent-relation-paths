<?php

declare(strict_types=1);

namespace Breekacho0\RelationPaths\Tests\Fixtures;

use Breekacho0\RelationPaths\RelationSegment;

final class BackendStaticKeyPost extends StaticKeyPost
{
    /**
     * @return RelationSegment<static, KeyAccount>
     */
    protected static function accountSegment(): RelationSegment
    {
        return BackendStaticKeyPostRelations::account();
    }
}
