<?php

namespace InternetGuru\LaravelUser\Support;

use App\Models\User;
use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use InternetGuru\LaravelUser\Enums\Role;
use InvalidArgumentException;

/**
 * What the application declared about its instances: which models they are, under which alias,
 * and which roles a user may hold in one.
 *
 * An instance is one unit of the application a user works in, such as a restaurant, a company or
 * a team. The alias from `ig-user.instance_models` is what the tables store, rather than the class
 * name or the application's global morph map, so renaming a model or mapping it elsewhere leaves
 * the stored memberships alone.
 */
class Instances
{
    public static function enabled(): bool
    {
        return (bool) config('ig-user.instances', false);
    }

    /**
     * @return array<string, class-string<Model>>
     */
    public static function models(): array
    {
        return config('ig-user.instance_models', []);
    }

    /**
     * @param  Model|class-string  $instance
     */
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

    /**
     * The instance an address names, by the alias and the model's own route key.
     */
    public static function find(string $alias, int|string $routeKey): ?Model
    {
        $class = self::models()[$alias] ?? null;

        return $class === null ? null : (new $class)->resolveRouteBinding($routeKey);
    }

    public static function findOrFail(string $alias, int|string $routeKey): Model
    {
        return self::find($alias, $routeKey) ?? abort(404);
    }

    /**
     * The instance a stored row belongs to, by the alias and the primary key.
     */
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

    /**
     * Where a member works in the instance: where a person lands after joining it.
     */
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

    /**
     * The address of one of the package's `instances.*` routes for an instance.
     *
     * @param  array<string, mixed>  $parameters
     */
    public static function route(string $name, Model $instance, array $parameters = []): string
    {
        return route("instances.$name", [
            'instanceType' => self::alias($instance),
            'instanceKey' => $instance->getRouteKey(),
            ...$parameters,
        ]);
    }

    /**
     * Roles a user may hold in an instance, from the least to the most privileged.
     *
     * @return list<Role>
     */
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

    /**
     * @return Role|null
     */
    public static function role(?string $value): ?BackedEnum
    {
        foreach (self::roles() as $role) {
            if ($role->value === $value) {
                return $role;
            }
        }

        return null;
    }

    /**
     * Roles a person may be given on joining, by a request or an invitation: MANAGER and above
     * are reached only by a promotion from inside.
     *
     * @return list<Role>
     */
    public static function joinRoles(): array
    {
        return array_values(array_filter(
            self::roles(),
            fn ($role): bool => $role->level() < User::MANAGER_LEVEL
        ));
    }

    /**
     * Roles an invitation may carry: the joining roles up to `ig-user.instance_invitation_max_role`.
     *
     * @return list<Role>
     */
    public static function invitationRoles(): array
    {
        $max = User::roles()::tryFrom((string) config('ig-user.instance_invitation_max_role'));

        return array_values(array_filter(
            self::joinRoles(),
            fn ($role): bool => $max !== null && $role->level() <= $max->level()
        ));
    }

    /**
     * @param  Role  $role
     */
    public static function isManager(BackedEnum $role): bool
    {
        return $role->level() >= User::MANAGER_LEVEL;
    }

    /**
     * The name of a role held in an instance, which an application words for its own domain
     * (`ig-user::user.instance-roles.*`) without renaming the roles of the whole application.
     *
     * @param  Role  $role
     */
    public static function roleLabel(BackedEnum $role): string
    {
        // @phpstan-ignore function.alreadyNarrowedType (an application's own roles enum may not word its roles for an instance)
        return method_exists($role, 'instanceTranslation') ? $role->instanceTranslation() : $role->translation();
    }
}
