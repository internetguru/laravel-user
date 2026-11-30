<?php

namespace InternetGuru\LaravelUser\Policies;

use Illuminate\Database\Eloquent\Model;
use InternetGuru\LaravelUser\Models\User;
use InternetGuru\LaravelUser\Support\InstanceContext;

/**
 * Who may look after the members of an instance. Registered for `UserInstanceRole` while
 * `ig-user.instances` is on, and called with the instance:
 *
 *     Gate::authorize('manageMembers', [UserInstanceRole::class, $restaurant]);
 *
 * Only the role held in that instance counts, never the role in the whole application, with one
 * exception: an administrator of the application looks after every instance.
 */
class UserInstancePolicy
{
    /**
     * See the members, change their roles, remove them, and approve or decline requests to join.
     */
    public function manageMembers(User $user, Model $instance): bool
    {
        return $user->isAdmin() || $this->level($user, $instance) >= User::MANAGER_LEVEL;
    }

    /**
     * Send and revoke invitations.
     */
    public function invite(User $user, Model $instance): bool
    {
        return $this->manageMembers($user, $instance);
    }

    /**
     * Ask to join. Open to every signed-in user; an application narrows it to close an instance.
     */
    public function requestToJoin(User $user, Model $instance): bool
    {
        return true;
    }

    protected function level(User $user, Model $instance): int
    {
        return app(InstanceContext::class)->role($user, $instance)?->level() ?? 0;
    }
}
