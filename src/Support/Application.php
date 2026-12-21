<?php

namespace InternetGuru\LaravelUser\Support;

use App\Models\User;
use BackedEnum;
use InternetGuru\LaravelUser\Enums\Role;

/** The whole application as the target of an invitation or a request, stored with a type and key no instance can have. */
class Application
{
    public const TYPE = 'app';

    public const KEY = 0;

    public static function name(): string
    {
        return (string) config('app.name');
    }

    public static function url(): string
    {
        return url('/');
    }

    public static function usersUrl(): string
    {
        return route('users.index');
    }

    public static function requestsEnabled(): bool
    {
        return (bool) config('ig-user.role_requests', false);
    }

    /** @return list<Role> the roles above the lowest one and below ADMIN, from the least to the most privileged */
    public static function roles(): array
    {
        $roles = array_values(array_filter(
            User::publicRolesArray(),
            fn ($role): bool => $role->level() > self::lowestLevel()
        ));
        usort($roles, fn ($a, $b): int => $a->level() <=> $b->level());

        return $roles;
    }

    /** @return list<Role> roles an invitation may carry, up to `invitation_max_role` */
    public static function invitationRoles(): array
    {
        $max = User::roles()::tryFrom((string) config('ig-user.invitation_max_role'));

        return array_values(array_filter(
            self::roles(),
            fn ($role): bool => $max !== null && $role->level() <= $max->level()
        ));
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

    /** @param  Role  $role */
    public static function roleLabel(BackedEnum $role): string
    {
        return $role->translation();
    }

    /** Someone above the lowest role already has a role in the application. */
    public static function hasRole(User $user): bool
    {
        return $user->role->level() > self::lowestLevel();
    }

    protected static function lowestLevel(): int
    {
        return min(array_map(fn ($role): int => $role->level(), User::roles()::cases()));
    }
}
