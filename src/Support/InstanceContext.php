<?php

namespace InternetGuru\LaravelUser\Support;

use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use InternetGuru\LaravelUser\Enums\Role;
use InternetGuru\LaravelUser\Models\UserInstanceRole;
use WeakMap;

/**
 * What one request knows about instances: the instance it works in and the roles it has already
 * looked up.
 *
 * Bound as scoped, so nothing here outlives the request under Octane. The roles are remembered
 * because a page asks for the same one many times over, once per policy check. They are forgotten
 * whenever a membership is saved or deleted through its model; a change written past the model is
 * seen by the next request.
 */
class InstanceContext
{
    private ?Model $current = null;

    /** @var array<string, Role|null> */
    private array $roles = [];

    /** @var WeakMap<Model, Role|null> */
    private WeakMap $assumed;

    public function __construct()
    {
        $this->assumed = new WeakMap;
    }

    /**
     * The instance the request works in, which the application sets, typically in a middleware.
     */
    public function setCurrent(?Model $instance): void
    {
        $this->current = $instance;
    }

    public function current(): ?Model
    {
        return $this->current;
    }

    /**
     * The role a user holds in an instance, or null when they are not its member.
     *
     * @return Role|null
     */
    public function role(Model $user, Model $instance): ?BackedEnum
    {
        if ($this->assumed->offsetExists($user)) {
            return $this->assumed[$user];
        }

        if (! $user->exists || ! $instance->exists) {
            return null;
        }

        $key = $this->key($user, $instance);
        if (! array_key_exists($key, $this->roles)) {
            $this->roles[$key] = UserInstanceRole::query()
                ->forInstance($instance)
                ->where('user_id', $user->getKey())
                ->first()
                ?->role;
        }

        return $this->roles[$key];
    }

    /**
     * Remember a role that was just read from the database, so the next check does not read an
     * older one.
     *
     * @param  Role|null  $role
     */
    public function prime(Model $user, Model $instance, ?BackedEnum $role): void
    {
        $this->roles[$this->key($user, $instance)] = $role;
    }

    /**
     * Give a user object a role in every instance without storing anything, for the role list,
     * which evaluates policies with sample accounts. Null stands for someone who is no member.
     *
     * @param  Role|null  $role
     */
    public function assume(Model $user, ?BackedEnum $role): void
    {
        $this->assumed[$user] = $role;
    }

    public function flush(): void
    {
        $this->roles = [];
    }

    private function key(Model $user, Model $instance): string
    {
        return $user->getKey() . '|' . Instances::alias($instance) . '|' . $instance->getKey();
    }
}
