<?php

namespace App\Policies;

use App\Models\Team;
use App\Models\User;

/**
 * Fixture policy of an instance model, whose abilities depend on the role held in the instance.
 */
class TeamPolicy
{
    public function serve(User $user, Team $team): bool
    {
        return $user->isOperatorPlusIn($team);
    }

    public function close(User $user, Team $team): bool
    {
        return $user->isManagerPlusIn($team);
    }
}
