<?php

namespace InternetGuru\LaravelUser\Support;

use App\Models\User;
use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use InternetGuru\LaravelUser\Contracts\HasInstanceTranslation;
use InternetGuru\LaravelUser\Enums\Role;
use InvalidArgumentException;

/** What the application declared about its instances: the models, their aliases and the roles held in one. */
class Instances
{
    public static function enabled(): bool
    {
        return (bool) config('ig-user.instances', false);
    }

    /** @return array<string, class-string<Model>> */
    public static function models(): array
    {
        return config('ig-user.instance_models', []);
    }

    /** @param  Model|class-string  $instance */
    public static function alias(Model|string $instance): string
    {
        foreach (self::models() as $alias => $class) {
            if (is_a($instance, $class, true)) {
                return $alias;
            }
        }

        throw new InvalidArgumentException(sprintf(
            '%s is not listed in ig-user.instance_models.',
            is_string($instance) ? $instance : $instance::class
        ));
    }

    public static function find(string $alias, int|string $routeKey): ?Model
    {
        $class = self::models()[$alias] ?? null;

        return $class === null ? null : (new $class)->resolveRouteBinding($routeKey);
    }

    /** A missing instance answers as a foreign one does, so the answer does not tell which instances exist. */
    public static function findOrFail(string $alias, int|string $routeKey): Model
    {
        /** @var User|null $user */
        $user = auth()->user();

        return self::find($alias, $routeKey) ?? abort($user?->isAdmin() ? 404 : 403);
    }

    public static function findByKey(string $alias, int|string $key): ?Model
    {
        $class = self::models()[$alias] ?? null;

        return $class === null ? null : $class::query()->find($key);
    }

    public static function name(Model $instance): string
    {
        return method_exists($instance, 'instanceName')
            ? $instance->instanceName()
            : (string) ($instance->getAttribute('name') ?? $instance->getKey());
    }

    public static function url(Model $instance): string
    {
        return method_exists($instance, 'instanceUrl') ? $instance->instanceUrl() : url('/');
    }

    public static function membersUrl(Model $instance): string
    {
        return method_exists($instance, 'instanceMembersUrl')
            ? $instance->instanceMembersUrl()
            : self::route('members.index', $instance);
    }

    /** @param  array<string, mixed>  $parameters */
    public static function route(string $name, Model $instance, array $parameters = []): string
    {
        return route("instances.$name", [
            'instanceType' => self::alias($instance),
            'instanceKey' => $instance->getRouteKey(),
            ...$parameters,
        ]);
    }

    /** @return list<Role> from the least to the most privileged */
    public static function roles(): array
    {
        $roles = [];
        foreach ((array) config('ig-user.instance_roles', []) as $value) {
            $role = User::roles()::tryFrom((string) $value);
            if ($role !== null) {
                $roles[] = $role;
            }
        }
        usort($roles, fn ($a, $b): int => $a->level() <=> $b->level());

        return $roles;
    }

    /** @return Role|null */
    public static function role(?string $value): ?BackedEnum
    {
        foreach (self::roles() as $role) {
            if ($role->value === $value) {
                return $role;
            }
        }

        return null;
    }

    /** @return list<Role> roles a request may give: MANAGER and above come only by promotion or an invitation */
    public static function joinRoles(): array
    {
        return array_values(array_filter(
            self::roles(),
            fn ($role): bool => $role->level() < User::MANAGER_LEVEL
        ));
    }

    /** @return list<Role> roles an invitation may carry, up to `instance_invitation_max_role` */
    public static function invitationRoles(): array
    {
        $max = User::roles()::tryFrom((string) config('ig-user.instance_invitation_max_role'));

        return array_values(array_filter(
            self::roles(),
            fn ($role): bool => $max !== null && $role->level() <= $max->level()
        ));
    }

    /** @param  Role  $role */
    public static function isManager(BackedEnum $role): bool
    {
        return $role->level() >= User::MANAGER_LEVEL;
    }

    public static function roleLabel(BackedEnum $role): string
    {
        if ($role instanceof HasInstanceTranslation) {
            return $role->instanceTranslation();
        }

        return method_exists($role, 'translation') ? (string) $role->translation() : (string) $role->value;
    }
}
