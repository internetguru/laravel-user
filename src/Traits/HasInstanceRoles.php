<?php

namespace InternetGuru\LaravelUser\Traits;

use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder;
use InternetGuru\LaravelUser\Enums\Role;
use InternetGuru\LaravelUser\Exceptions\InstanceMembershipException;
use InternetGuru\LaravelUser\Models\UserInstanceRole;
use InternetGuru\LaravelUser\Support\InstanceContext;
use InternetGuru\LaravelUser\Support\Instances;

/** Roles held in single instances, for the application's User; the magic `is{Role}()` methods ask about the whole application. */
trait HasInstanceRoles
{
    public static function bootHasInstanceRoles(): void
    {
        static::deleting(function (self $user) {
            $user->assertNotLastInstanceManager();

            // One by one, so each fires InstanceMemberRemoved, which a cascade in the database would not
            $user->instanceMemberships()->get()->each->delete();
        });
    }

    /** @return HasMany<UserInstanceRole, $this> */
    public function instanceMemberships(): HasMany
    {
        return $this->hasMany(UserInstanceRole::class, 'user_id');
    }

    /** @return Role|null */
    public function instanceRole(Model $instance): ?BackedEnum
    {
        return app(InstanceContext::class)->role($this, $instance);
    }

    public function isMemberOf(Model $instance): bool
    {
        return $this->instanceRole($instance) !== null;
    }

    /** @param  Role  $role */
    public function hasInstanceRole(Model $instance, BackedEnum $role): bool
    {
        return $this->instanceRole($instance) === $role;
    }

    /** @param  Role  $role */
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

    /** @param  class-string<Model>  $instanceClass */
    public function instanceIds(string $instanceClass): Builder
    {
        return $this->instanceMemberships()
            ->where('instance_type', Instances::alias($instanceClass))
            ->select('instance_id')
            ->toBase();
    }

    /** @throws InstanceMembershipException when deleting the account would leave an instance without a manager */
    public function assertNotLastInstanceManager(): void
    {
        foreach ($this->instanceMemberships()->get() as $membership) {
            if (! Instances::isManager($membership->role)) {
                continue;
            }

            $otherManagers = UserInstanceRole::query()
                ->where('instance_type', $membership->instance_type)
                ->where('instance_id', $membership->instance_id)
                ->where('user_id', '!=', $this->getKey())
                ->get()
                ->filter(fn (UserInstanceRole $member): bool => Instances::isManager($member->role));
            $instance = $membership->resolveInstance();

            if ($otherManagers->isEmpty() && $instance !== null) {
                throw InstanceMembershipException::lastManagerAccount($instance);
            }
        }
    }
}
