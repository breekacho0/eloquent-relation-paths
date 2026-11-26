<?php

declare(strict_types=1);

namespace Breekacho0\RelationPaths\Exceptions;

use InvalidArgumentException;

final class MissingRelationKey extends InvalidArgumentException
{
    public function __construct(
        public readonly string $relationPath,
        public readonly string $column,
        string $segment,
    ) {
        parent::__construct(sprintf(
            'Relation path "%s": column "%s" required to hydrate segment "%s" is missing from the select.',
            $relationPath,
            $column,
            $segment,
        ));
    }
}
