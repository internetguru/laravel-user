<?php

namespace Tests\Concerns;

use InternetGuru\LaravelUser\Models\User as BaseUser;
use InternetGuru\LaravelUser\Policies\UserPolicy;

/** A policy of an application that lets managers set roles without looking at the target. */
class LenientRolePolicy extends UserPolicy
{
    public function setRole(BaseUser $user, BaseUser $targetUser, int $newLevel): bool
    {
        return $user->isManagerPlus();
    }
}
