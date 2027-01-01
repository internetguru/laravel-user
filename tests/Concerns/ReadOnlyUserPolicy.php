<?php

namespace Tests\Concerns;

use InternetGuru\LaravelUser\Models\User;
use InternetGuru\LaravelUser\Policies\UserPolicy;

/**
 * Lets everyone open a user detail, as an application may
 */
class ReadOnlyUserPolicy extends UserPolicy
{
    public function view(User $user, User $targetUser): bool
    {
        return true;
    }
}
