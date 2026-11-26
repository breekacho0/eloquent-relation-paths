<?php

declare(strict_types=1);

namespace Breekacho0\RelationPaths\Exceptions;

use InvalidArgumentException;

final class UnsupportedRelationType extends InvalidArgumentException
{
    public function __construct(public readonly string $relationPath, string $segment, string $relationClass)
    {
        parent::__construct(sprintf(
            'Relation path "%s": segment "%s" is %s; key checks and column projection are supported only for BelongsTo, HasOne, HasMany and BelongsToMany (not MorphToMany).',
            $relationPath,
            $segment,
            $relationClass,
        ));
    }
}
