<?php

namespace Tests\Concerns;

use InternetGuru\LaravelUser\Models\User as BaseUser;
use InternetGuru\LaravelUser\Policies\UserPolicy;

/** A policy where only administrators set roles. */
class StrictRolePolicy extends UserPolicy
{
    public function setRole(BaseUser $user, BaseUser $targetUser, int $newLevel): bool
    {
        return $user->isAdmin();
    }
}
