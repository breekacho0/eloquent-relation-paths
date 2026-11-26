<?php

declare(strict_types=1);

namespace Breekacho0\RelationPaths\Tests\Fixtures;

use Breekacho0\RelationPaths\RelationSegment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Counts calls of the relation method: each call is a Relation built by the resolver.
 */
final class CountingKeyPost extends Model
{
    public static int $accountCalls = 0;

    protected $table = 'key_posts';

    public $timestamps = false;

    /**
     * @return RelationSegment<CountingKeyPost, KeyAccount>
     */
    public static function accountSegment(): RelationSegment
    {
        return new RelationSegment(self::class, 'account', KeyAccount::class);
    }

    /**
     * @return BelongsTo<KeyAccount, $this>
     */
    public function account(): BelongsTo
    {
        self::$accountCalls++;

        return $this->belongsTo(KeyAccount::class, 'account_id');
    }
}
