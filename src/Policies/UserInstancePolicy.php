<?php

namespace InternetGuru\LaravelUser\Policies;

use Illuminate\Database\Eloquent\Model;
use InternetGuru\LaravelUser\Models\User;
use InternetGuru\LaravelUser\Support\InstanceContext;

/** Only the role held in the instance counts here, apart from an administrator of the application, who looks after every instance. */
class UserInstancePolicy
{
    public function manageMembers(User $user, Model $instance): bool
    {
        return $user->isAdmin() || $this->level($user, $instance) >= User::MANAGER_LEVEL;
    }

    public function invite(User $user, Model $instance): bool
    {
        return $this->manageMembers($user, $instance);
    }

    public function requestToJoin(User $user, Model $instance): bool
    {
        return true;
    }

    protected function level(User $user, Model $instance): int
    {
        return app(InstanceContext::class)->role($user, $instance)?->level() ?? 0;
    }
}
