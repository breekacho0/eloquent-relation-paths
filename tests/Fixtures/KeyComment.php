<?php

declare(strict_types=1);

namespace Breekacho0\RelationPaths\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;

final class KeyComment extends Model
{
    protected $table = 'key_comments';

    public $timestamps = false;

    /**
     * @param  Builder  $query
     */
    public function newEloquentBuilder($query): KeyCommentQuery
    {
        return new KeyCommentQuery($query);
    }
}
