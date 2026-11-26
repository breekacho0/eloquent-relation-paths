<?php

declare(strict_types=1);

namespace Breekacho0\RelationPaths\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * @property string $name
 * @property Pivot $pivot
 */
final class KeyAccount extends Model
{
    protected $table = 'key_accounts';

    public $timestamps = false;

    /**
     * @return HasMany<KeyPost, $this>
     */
    public function posts(): HasMany
    {
        return $this->hasMany(KeyPost::class, 'account_id');
    }
}
