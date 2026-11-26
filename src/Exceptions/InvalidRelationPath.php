<?php

declare(strict_types=1);

namespace Breekacho0\RelationPaths\Exceptions;

use InvalidArgumentException;

final class InvalidRelationPath extends InvalidArgumentException
{
    public static function incompatibleSource(string $relation, string $actualClass, string $declaredClass): self
    {
        return new self(sprintf(
            'Relation "%s" is declared for source model %s, but the path is at %s.',
            $relation,
            $declaredClass,
            $actualClass,
        ));
    }

    public static function incompatibleRelated(string $relation, string $sourceClass, string $declaredClass, string $actualClass): self
    {
        return new self(sprintf(
            'Relation "%s" on %s is declared to return %s, but returns %s.',
            $relation,
            $sourceClass,
            $declaredClass,
            $actualClass,
        ));
    }

    public static function polymorphic(string $relation, string $modelClass): self
    {
        return new self(sprintf('Relation "%s" on %s is polymorphic (MorphTo), which relation paths do not support.', $relation, $modelClass));
    }

    public static function incompatibleRoot(string $path, string $pathRoot, string $rootModel): self
    {
        return new self(sprintf(
            'Relation path "%s" is rooted at %s, which is not compatible with root model %s.',
            $path,
            $pathRoot,
            $rootModel,
        ));
    }

    public static function missingMethod(string $relation, string $modelClass): self
    {
        return new self(sprintf('Public relation method "%s" does not exist on %s.', $relation, $modelClass));
    }

    public static function notARelation(string $relation, string $modelClass): self
    {
        return new self(sprintf('Method "%s" on %s does not return a Relation.', $relation, $modelClass));
    }
}
