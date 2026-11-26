<?php

declare(strict_types=1);

namespace Breekacho0\RelationPaths\Tests\Fixtures\Compiled;

use Breekacho0\RelationPaths\RelationSegment;
use Breekacho0\RelationPaths\Tests\Fixtures\KeyAccount;
use Breekacho0\RelationPaths\Tests\Fixtures\KeyPost;

final class KeyPostRelations
{
    /**
     * @return RelationSegment<KeyPost, KeyAccount>
     */
    public static function account(): RelationSegment
    {
        return new RelationSegment(KeyPost::class, 'account', KeyAccount::class);
    }
}
