<?php

declare(strict_types=1);

namespace Breekacho0\RelationPaths\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Query\Builder;

class KeyPost extends Model
{
    protected $table = 'key_posts';

    public $timestamps = false;

    /**
     * @param  Builder  $query
     * @return KeyPostQuery<static>
     */
    public function newEloquentBuilder($query): KeyPostQuery
    {
        /** @var KeyPostQuery<static> $builder */
        $builder = new KeyPostQuery($query);

        return $builder;
    }

    /**
     * @return BelongsTo<KeyAccount, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(KeyAccount::class, 'account_id');
    }

    /**
     * @return BelongsTo<KeyAccount, $this>
     */
    public function accountNameOnly(): BelongsTo
    {
        return $this->belongsTo(KeyAccount::class, 'account_id')->select('name');
    }

    /**
     * @return HasMany<KeyComment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(KeyComment::class, 'post_id');
    }

    /**
     * @return BelongsToMany<KeyAccount, $this>
     */
    public function watchers(): BelongsToMany
    {
        return $this->belongsToMany(KeyAccount::class, 'key_post_watchers', 'post_id', 'account_id')
            ->withPivot('id')
            ->withTimestamps();
    }

    /**
     * @return BelongsToMany<KeyAccount, $this>
     */
    public function customWatchers(): BelongsToMany
    {
        return $this->belongsToMany(KeyAccount::class, 'key_post_watchers', 'post_id', 'account_id', 'slug', 'code');
    }

    /**
     * @return MorphToMany<KeyAccount, $this>
     */
    public function morphWatchers(): MorphToMany
    {
        return $this->morphToMany(KeyAccount::class, 'watchable', 'key_post_watchers', 'post_id', 'account_id');
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function subject(): MorphTo
    {
        return $this->morphTo('subject');
    }

    public function notRelation(): string
    {
        return 'not a relation';
    }
}
