<?php

namespace InternetGuru\LaravelUser\Support;

use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use InternetGuru\LaravelUser\Enums\Role;
use InternetGuru\LaravelUser\Models\UserInstanceRole;
use WeakMap;

/** What one request knows about instances; bound as scoped, so nothing outlives the request under Octane. */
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

    public function setCurrent(?Model $instance): void
    {
        $this->current = $instance;
    }

    public function current(): ?Model
    {
        return $this->current;
    }

    /** @return Role|null */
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

    /** @param  Role|null  $role  just read from the database, so the next check does not use an older one */
    public function prime(Model $user, Model $instance, ?BackedEnum $role): void
    {
        $this->roles[$this->key($user, $instance)] = $role;
    }

    /** @param  Role|null  $role  held in every instance by this object only, for the role list's sample accounts */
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
