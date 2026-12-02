<?php

namespace InternetGuru\LaravelUser\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use InternetGuru\LaravelUser\Enums\Role;
use InternetGuru\LaravelUser\Traits\BelongsToInstance;
use SensitiveParameter;

/**
 * @property string $email
 * @property Role $role
 * @property string $token_hash
 * @property int|null $invited_by
 * @property Carbon $expires_at
 * @property Carbon|null $accepted_at
 * @property Carbon|null $revoked_at
 * @property-read User|null $inviter
 */
class UserInstanceInvitation extends Model
{
    use BelongsToInstance;
    use MassPrunable;

    public const TOKEN_LENGTH = 48;

    protected $fillable = [
        'instance_type',
        'instance_id',
        'email',
        'role',
        'token_hash',
        'invited_by',
        'expires_at',
        'accepted_at',
        'accepted_by',
        'revoked_at',
    ];

    protected $hidden = [
        'token_hash',
    ];

    protected function casts(): array
    {
        return [
            'role' => User::roles(),
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /** @return Attribute<string, string> */
    protected function email(): Attribute
    {
        return Attribute::make(
            set: fn (string $value) => Str::lower($value),
        );
    }

    public static function hashToken(#[SensitiveParameter] string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopePending(Builder $query): Builder
    {
        return $query
            ->whereNull($this->qualifyColumn('accepted_at'))
            ->whereNull($this->qualifyColumn('revoked_at'))
            ->where($this->qualifyColumn('expires_at'), '>', now());
    }

    /** @return Builder<static> */
    public function prunable(): Builder
    {
        $days = (int) config('ig-user.instance_prune_days', 30);
        $before = now()->subDays($days);

        return static::query()
            ->when($days <= 0, fn (Builder $none) => $none->whereRaw('1 = 0'))
            ->where(fn (Builder $settled) => $settled
                ->where('accepted_at', '<', $before)
                ->orWhere('revoked_at', '<', $before)
                ->orWhere('expires_at', '<', $before));
    }

    /** @return BelongsTo<User, $this> */
    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }
}
