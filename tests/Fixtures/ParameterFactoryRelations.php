<?php

declare(strict_types=1);

namespace Breekacho0\RelationPaths\Tests\Fixtures;

use Breekacho0\RelationPaths\RelationSegment;

/**
 * The factory requires an argument: building the cache must fail.
 */
final class ParameterFactoryRelations
{
    /**
     * @return RelationSegment<KeyPost, KeyAccount>
     */
    public static function account(string $name): RelationSegment
    {
        return new RelationSegment(KeyPost::class, $name, KeyAccount::class);
    }
}
