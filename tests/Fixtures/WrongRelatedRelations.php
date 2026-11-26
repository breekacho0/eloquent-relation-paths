<?php

declare(strict_types=1);

namespace Breekacho0\RelationPaths\Tests\Fixtures;

use Breekacho0\RelationPaths\RelationSegment;
use Illuminate\Database\Eloquent\Model;

final class WrongRelatedRelations
{
    /**
     * @return RelationSegment<KeyPost, KeyComment>
     */
    public static function accountAsComment(): RelationSegment
    {
        return new RelationSegment(KeyPost::class, 'account', KeyComment::class);
    }

    /**
     * The name matches KeyPost::account(), but a different source is declared.
     *
     * @return RelationSegment<KeyAccount, KeyAccount>
     */
    public static function accountFromWrongSource(): RelationSegment
    {
        return new RelationSegment(KeyAccount::class, 'account', KeyAccount::class);
    }

    /**
     * @return RelationSegment<KeyPost, Model>
     */
    public static function overGeneralAccount(): RelationSegment
    {
        return new RelationSegment(KeyPost::class, 'account', Model::class);
    }
}
