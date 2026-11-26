<?php

declare(strict_types=1);

namespace Breekacho0\RelationPaths\Tests\Fixtures;

use Breekacho0\RelationPaths\RelationSegment;
use Illuminate\Database\Eloquent\Model;

final class KeyPostRelations
{
    /**
     * @return RelationSegment<KeyPost, KeyAccount>
     */
    public static function account(): RelationSegment
    {
        return new RelationSegment(KeyPost::class, 'account', KeyAccount::class);
    }

    /**
     * @return RelationSegment<KeyPost, KeyAccount>
     */
    public static function accountNameOnly(): RelationSegment
    {
        return new RelationSegment(KeyPost::class, 'accountNameOnly', KeyAccount::class);
    }

    /**
     * @return RelationSegment<KeyPost, KeyComment>
     */
    public static function comments(): RelationSegment
    {
        return new RelationSegment(KeyPost::class, 'comments', KeyComment::class);
    }

    /**
     * @return RelationSegment<KeyPost, KeyAccount>
     */
    public static function watchers(): RelationSegment
    {
        return new RelationSegment(KeyPost::class, 'watchers', KeyAccount::class);
    }

    /**
     * @return RelationSegment<KeyPost, KeyAccount>
     */
    public static function customWatchers(): RelationSegment
    {
        return new RelationSegment(KeyPost::class, 'customWatchers', KeyAccount::class);
    }

    /**
     * @return RelationSegment<KeyPost, KeyAccount>
     */
    public static function morphWatchers(): RelationSegment
    {
        return new RelationSegment(KeyPost::class, 'morphWatchers', KeyAccount::class);
    }

    /**
     * Polymorphic relation: there is no declarable related model, so the segment is rejected by the resolver.
     *
     * @return RelationSegment<KeyPost, Model>
     */
    public static function subject(): RelationSegment
    {
        return new RelationSegment(KeyPost::class, 'subject', Model::class);
    }

    /**
     * @return RelationSegment<KeyPost, KeyAccount>
     */
    public static function notRelation(): RelationSegment
    {
        return new RelationSegment(KeyPost::class, 'notRelation', KeyAccount::class);
    }

    /**
     * @return RelationSegment<KeyPost, KeyAccount>
     */
    public static function missing(): RelationSegment
    {
        return new RelationSegment(KeyPost::class, 'missing', KeyAccount::class);
    }
}
