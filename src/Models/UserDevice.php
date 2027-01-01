<?php

namespace InternetGuru\LaravelUser\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use InternetGuru\LaravelUser\Support\Browser;

/**
 * A browser somebody is signed in with.
 *
 * @property string $user_id
 * @property string $device_key
 * @property string $sign_in_key
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property Carbon|null $signed_in_at
 * @property Carbon $active_at
 */
class UserDevice extends Model
{
    use MassPrunable;

    // As long as the remember-me cookie, after which the device has to sign in again
    public const DAYS = 400;

    // A little over how often the activity is recorded
    private const ACTIVE_MINUTES = 10;

    protected $table = 'user_device_sessions';

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'device_key',
        'sign_in_key',
        'ip_address',
        'user_agent',
        'signed_in_at',
        'active_at',
    ];

    protected function casts(): array
    {
        return [
            'signed_in_at' => 'datetime',
            'active_at' => 'datetime',
        ];
    }

    public function browser(): Browser
    {
        return new Browser((string) $this->user_agent);
    }

    public function isActive(): bool
    {
        return $this->active_at->greaterThan(now()->subMinutes(self::ACTIVE_MINUTES));
    }

    /** @return Builder<static> */
    public function prunable(): Builder
    {
        return static::query()->where('active_at', '<', now()->subDays(self::DAYS));
    }
}
