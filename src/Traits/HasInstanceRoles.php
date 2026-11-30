<?php

namespace InternetGuru\LaravelUser\Traits;

use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder;
use InternetGuru\LaravelUser\Enums\Role;
use InternetGuru\LaravelUser\Models\UserInstanceRole;
use InternetGuru\LaravelUser\Support\InstanceContext;
use InternetGuru\LaravelUser\Support\Instances;

/**
 * Roles a user holds in single instances of the application, for the application's User model.
 *
 * A member of an instance keeps the lowest role in the application as a whole, and the two are
 * never mixed: `isManagerPlus()` asks about the application, `isManagerPlusIn($restaurant)` about
 * one instance. The magic `is{Role}()` methods do not reach the instance checks, which is why
 * they are spelled out here; an application with roles of its own adds its own next to them.
 */
trait HasInstanceRoles // @phpstan-ignore trait.unused (used by the applications)
{
    /**
     * Deleting an account removes its memberships one by one, so each fires `InstanceMemberRemoved`,
     * which a cascade in the database would not.
     */
    public static function bootHasInstanceRoles(): void
    {
        static::deleting(function ($user) {
            $user->instanceMemberships()->get()->each->delete();
        });
    }

    /**
     * @return HasMany<UserInstanceRole, $this>
     */
    public function instanceMemberships(): HasMany
    {
        return $this->hasMany(UserInstanceRole::class, 'user_id');
    }

    /**
     * The role held in an instance, or null when the user is not its member.
     *
     * @return Role|null
     */
    public function instanceRole(Model $instance): ?BackedEnum
    {
        return app(InstanceContext::class)->role($this, $instance);
    }

    public function isMemberOf(Model $instance): bool
    {
        return $this->instanceRole($instance) !== null;
    }

    /**
     * @param  Role  $role
     */
    public function hasInstanceRole(Model $instance, BackedEnum $role): bool
    {
        return $this->instanceRole($instance) === $role;
    }

    /**
     * @param  Role  $role
     */
    public function hasInstanceRoleAtLeast(Model $instance, BackedEnum $role): bool
    {
        return ($this->instanceRole($instance)?->level() ?? 0) >= $role->level();
    }

    public function isOperatorPlusIn(Model $instance): bool
    {
        return $this->hasInstanceRoleAtLeast($instance, static::roles()::OPERATOR);
    }

    public function isSupervisorPlusIn(Model $instance): bool
    {
        return $this->hasInstanceRoleAtLeast($instance, static::roles()::SUPERVISOR);
    }

    public function isManagerPlusIn(Model $instance): bool
    {
        return $this->hasInstanceRoleAtLeast($instance, static::roles()::MANAGER);
    }

    public function isManagerIn(Model $instance): bool
    {
        return $this->hasInstanceRole($instance, static::roles()::MANAGER);
    }

    /**
     * The keys of the instances of one model the user is a member of, as a subquery:
     *
     *     Venue::query()->whereIn('restaurant_id', $user->instanceIds(Restaurant::class))
     *
     * @param  class-string<Model>  $instanceClass
     */
    public function instanceIds(string $instanceClass): Builder
    {
        return $this->instanceMemberships()
            ->where('instance_type', Instances::alias($instanceClass))
            ->select('instance_id')
            ->toBase();
    }
}
