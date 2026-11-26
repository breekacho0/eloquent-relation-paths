<?php

declare(strict_types=1);

namespace Breekacho0\RelationPaths\Tests\Fixtures;

/**
 * The factory returns something other than a RelationSegment: building the cache must fail.
 */
final class NonSegmentFactoryRelations
{
    public static function account(): string
    {
        return 'account';
    }
}
