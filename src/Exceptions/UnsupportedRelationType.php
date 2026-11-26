<?php

declare(strict_types=1);

namespace Breekacho0\RelationPaths\Exceptions;

use InvalidArgumentException;

final class UnsupportedRelationType extends InvalidArgumentException
{
    public function __construct(public readonly string $relationPath, string $segment, string $relationClass)
    {
        parent::__construct(sprintf(
            'Relation path "%s": segment "%s" is %s; column projection is supported only for BelongsTo, HasOne and HasMany.',
            $relationPath,
            $segment,
            $relationClass,
        ));
    }
}
