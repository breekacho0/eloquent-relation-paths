<?php

declare(strict_types=1);

namespace Breekacho0\RelationPaths\Tests\Fixtures;

use Breekacho0\RelationPaths\RelationLoad;
use Breekacho0\RelationPaths\RelationPath;
use Breekacho0\RelationPaths\RelationPaths;
use Breekacho0\RelationPaths\RelationSegment;

/**
 * Job Site pattern: a model builds its own load list with `static`, subclasses swap the first segment.
 */
class StaticKeyPost extends KeyPost
{
    /**
     * Old style: explicit root through `static::class`.
     *
     * @return list<RelationLoad<static>>
     */
    public static function explicitRootLoads(): array
    {
        $account = RelationPath::from(static::class, static::accountSegment());

        return [
            RelationLoad::of($account)->columns('id'),
            RelationLoad::of($account->then(KeyAccountRelations::posts()))->columns('id', 'account_id'),
            RelationLoad::of(RelationPath::from(static::class, KeyPostRelations::comments())),
        ];
    }

    /**
     * New style: a segment is a path, no root is named.
     *
     * @return list<RelationLoad<static>>
     */
    public static function segmentLoads(): array
    {
        $account = static::accountSegment();

        return [
            RelationLoad::of($account)->columns('id'),
            RelationLoad::of($account->then(KeyAccountRelations::posts()))->columns('id', 'account_id'),
            RelationLoad::of(KeyPostRelations::comments()),
            RelationLoad::of(KeyPostRelations::account()->then(KeyAccountRelations::posts())),
        ];
    }

    /**
     * The static entry inside the model: the root is `static` from the query.
     *
     * @return KeyPostQuery<static>
     */
    public static function snippetQuery(): KeyPostQuery
    {
        $query = RelationPaths::whereHas(static::query(), KeyPostRelations::comments());

        return RelationPaths::with($query, static::accountSegment(), KeyPostRelations::comments(), ...static::segmentLoads());
    }

    public function loadSnippet(): void
    {
        RelationPaths::loadModel($this, ...static::segmentLoads());
        RelationPaths::load($this->newCollection([$this]), static::accountSegment(), KeyPostRelations::comments(), ...static::explicitRootLoads());
    }

    /**
     * @return RelationSegment<static, KeyAccount>
     */
    protected static function accountSegment(): RelationSegment
    {
        return KeyPostRelations::account();
    }
}
