<?php

namespace InternetGuru\LaravelUser\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use InternetGuru\LaravelUser\Traits\BelongsToInstance;

/**
 * @property int $user_id
 * @property Carbon|null $declined_at
 * @property Carbon $created_at
 * @property-read User|null $user
 */
class UserInstanceRequest extends Model
{
    use BelongsToInstance;
    use MassPrunable;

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

    public static function expiry(): Carbon
    {
        return now()->subDays((int) config('ig-user.instance_request_days', 30));
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopePending(Builder $query): Builder
    {
        return $query
            ->whereNull($this->qualifyColumn('declined_at'))
            ->where($this->qualifyColumn('created_at'), '>', self::expiry());
    }

    public function isPending(): bool
    {
        return $this->declined_at === null && $this->created_at->greaterThan(self::expiry());
    }

    /** @return Builder<static> */
    public function prunable(): Builder
    {
        $days = (int) config('ig-user.instance_prune_days', 30);
        $before = now()->subDays($days);

        return static::query()
            ->when($days <= 0, fn (Builder $none) => $none->whereRaw('1 = 0'))
            ->where(fn (Builder $settled) => $settled
                ->where('declined_at', '<', $before)
                ->orWhere('created_at', '<', self::expiry()->subDays($days)));
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
