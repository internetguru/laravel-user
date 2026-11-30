<?php

namespace InternetGuru\LaravelUser\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InternetGuru\LaravelUser\Enums\Role;
use InternetGuru\LaravelUser\Events\InstanceMemberAdded;
use InternetGuru\LaravelUser\Events\InstanceMemberRemoved;
use InternetGuru\LaravelUser\Support\InstanceContext;
use InternetGuru\LaravelUser\Traits\BelongsToInstance;

/**
 * The role a user holds in one instance of the application.
 *
 * @property int $user_id
 * @property Role $role
 * @property int|null $granted_by
 * @property-read User|null $user
 */
class UserInstanceRole extends Model
{
    use BelongsToInstance;

    protected $fillable = [
        'instance_type',
        'instance_id',
        'user_id',
        'role',
        'granted_by',
    ];

    protected function casts(): array
    {
        return [
            'role' => User::roles(),
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn () => app(InstanceContext::class)->flush());
        static::deleted(fn () => app(InstanceContext::class)->flush());
        static::created(fn (self $membership) => InstanceMemberAdded::dispatch($membership));
        static::deleted(fn (self $membership) => InstanceMemberRemoved::dispatch($membership));
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
