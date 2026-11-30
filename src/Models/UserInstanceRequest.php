<?php

namespace InternetGuru\LaravelUser\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use InternetGuru\LaravelUser\Traits\BelongsToInstance;

/**
 * A user asking to join an instance. One row per user and instance: it waits, is deleted once
 * approved, or stays declined until the user may ask again.
 *
 * @property int $user_id
 * @property Carbon|null $declined_at
 * @property-read User|null $user
 */
class UserInstanceRequest extends Model
{
    use BelongsToInstance;

    protected $fillable = [
        'instance_type',
        'instance_id',
        'user_id',
        'declined_at',
        'decided_by',
    ];

    protected function casts(): array
    {
        return [
            'declined_at' => 'datetime',
        ];
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopePending(Builder $query): Builder
    {
        return $query->whereNull($this->qualifyColumn('declined_at'));
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
