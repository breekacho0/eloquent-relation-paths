<?php

declare(strict_types=1);

namespace Breekacho0\RelationPaths\Tests\Fixtures;

/**
 * A segments class without public static factories: building the cache must fail.
 */
final class NoFactoryRelations
{
    public function account(): string
    {
        return 'not static';
    }
}
