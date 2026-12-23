<?php

namespace InternetGuru\LaravelUser\Support;

use App\Models\User;
use BackedEnum;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use InternetGuru\LaravelUser\Enums\Role;
use InternetGuru\LaravelUser\Exceptions\InstanceMembershipException;
use InternetGuru\LaravelUser\Models\UserInstanceInvitation;
use InternetGuru\LaravelUser\Models\UserInstanceRequest;
use InternetGuru\LaravelUser\Notifications\InstanceInvitationAcceptedNotification;
use InternetGuru\LaravelUser\Notifications\InstanceInvitationNotification;
use InternetGuru\LaravelUser\Notifications\InstanceRequestApprovedNotification;
use InternetGuru\LaravelUser\Notifications\InstanceRequestNotification;
use SensitiveParameter;

/**
 * Invitations to a role in the whole application and requests for one. They follow the rules of setting a role by hand:
 * whoever may list the users (`viewAny`) invites and decides requests as far as `setRole` lets them give the role, never
 * above their own, and getting a role this way never lowers one already held.
 */
class ApplicationMemberships extends Memberships
{
    /**
     * @param  Role  $role
     * @return array{0: UserInstanceInvitation, 1: string} the invitation and its link, which is not kept anywhere
     */
    public function invite(string $email, BackedEnum $role, User $by): array
    {
        [$token, $url] = $this->newLink();

        $invitation = DB::transaction(function () use ($email, $role, $by, $token) {
            $inviter = $this->lockedUser($by);
            Gate::forUser($inviter)->authorize('viewAny', User::class);

            if (! in_array($role, $this->invitableRoles($inviter), true)) {
                throw InstanceMembershipException::roleNotAllowed();
            }

            $this->assertFewInvitationsTo(Application::TYPE, Application::KEY, $email);
            $days = (int) config('ig-user.instance_invitation_days', 7);

            return $this->storeInvitation(Application::TYPE, Application::KEY, $email, $role, $inviter, $token, $days);
        }, self::ATTEMPTS);

        Log::info('Application invitation made', ['invitation' => $invitation->getKey(), 'user' => $by->getKey()]);
        if ($this->mailsInvitationTo($invitation->email)) {
            $notification = new InstanceInvitationNotification(null, $invitation->role, $by->name, $url, $invitation->expires_at);
            Notification::route('mail', $invitation->email)->notify($notification->locale(app()->getLocale()));
        }

        return [$invitation, $url];
    }

    public function revoke(UserInstanceInvitation $invitation, User $by): void
    {
        Gate::forUser($by)->authorize('viewAny', User::class);

        UserInstanceInvitation::query()
            ->forApplication()
            ->whereKey($invitation->getKey())
            ->pending()
            ->update(['revoked_at' => now()]);
    }

    public function accept(#[SensitiveParameter] string $token, User $user): User
    {
        [$user, $role, $inviter, $invitation] = DB::transaction(function () use ($token, $user) {
            $invitation = $this->findInvitation($token);
            if ($invitation === null || ! $invitation->isForApplication()) {
                throw InstanceMembershipException::invitationInvalid();
            }

            $role = $this->redeemableRole($invitation) ?? throw InstanceMembershipException::invitationInvalid();

            if (! $this->mayRedeem($invitation, $user)) {
                throw InstanceMembershipException::invitationInDemo();
            }

            $user = $this->lockedUser($user);

            // Someone who already holds that much keeps the role, and the link stays usable
            if ($user->role->level() >= $role->level()) {
                throw InstanceMembershipException::alreadyHasRole();
            }
            // As if the inviter set the role by hand now
            $inviter = $invitation->inviter === null ? null : $this->lockedUser($invitation->inviter);
            if ($inviter === null || ! Gate::forUser($inviter)->allows('setRole', [$user, $role->level()])) {
                throw InstanceMembershipException::invitationInvalid();
            }

            $this->consume($invitation, $user);
            $this->grant($user, $role);
            UserInstanceRequest::query()->forApplication()->pending()->where('user_id', $user->getKey())->delete();

            return [$user, $role, $inviter, $invitation];
        }, self::ATTEMPTS);

        Log::info('Application invitation accepted', ['user' => $user->getKey(), 'role' => $role->value, 'invitation' => $invitation->getKey(), 'inviter' => $inviter->getKey()]);
        if (! $inviter->is($user)) {
            $inviter->notify($this->localized(new InstanceInvitationAcceptedNotification(null, $user, $role), $inviter));
        }

        return $user;
    }

    public function request(User $user): UserInstanceRequest
    {
        if (! Application::requestsEnabled()) {
            throw InstanceMembershipException::requestsDisabled();
        }

        [$request, $isNew] = DB::transaction(function () use ($user) {
            $user = $this->lockedUser($user);

            if (Application::hasRole($user)) {
                throw InstanceMembershipException::alreadyHasRole();
            }

            $request = UserInstanceRequest::query()
                ->forApplication()
                ->where('user_id', $user->getKey())
                ->lockForUpdate()
                ->first();

            if ($request?->isPending()) {
                return [$request, false];
            }

            if ($this->askedTooSoon($request)) {
                throw InstanceMembershipException::roleRequestTooSoon();
            }
            $this->assertFewWaitingRequests($user);
            $request?->delete();

            $request = UserInstanceRequest::create([
                'instance_type' => Application::TYPE,
                'instance_id' => Application::KEY,
                'user_id' => $user->getKey(),
            ]);

            return [$request, true];
        }, self::ATTEMPTS);

        if ($isNew) {
            Log::info('Application role requested', ['user' => $user->getKey()]);
            foreach ($this->deciders() as $recipient) {
                $recipient->notify($this->localized(new InstanceRequestNotification(null, $user), $recipient));
            }
        }

        return $request;
    }

    /** @param  Role  $role */
    public function approve(UserInstanceRequest $request, BackedEnum $role, User $by): User
    {
        [$user, $granted] = DB::transaction(function () use ($request, $role, $by) {
            $by = $this->lockedUser($by);
            $waiting = $this->lockedRequest($request);
            $user = $waiting->user ?? throw InstanceMembershipException::requestGone();
            $user = $this->lockedUser($user);

            if (! in_array($role, $this->approvableRoles($by), true)) {
                throw InstanceMembershipException::roleNotAllowed();
            }
            if (! Gate::forUser($by)->allows('setRole', [$user, $role->level()])) {
                throw InstanceMembershipException::roleNotAllowed();
            }

            $waiting->delete();

            return [$user, $this->grant($user, $role)];
        }, self::ATTEMPTS);

        Log::info('Application role request approved', ['user' => $user->getKey(), 'role' => $role->value, 'by' => $by->getKey()]);
        // Someone given a role by hand meanwhile is told nothing about a request that changed nothing
        if ($granted) {
            $user->notify($this->localized(new InstanceRequestApprovedNotification(null, $user->role), $user));
        }

        return $user;
    }

    public function decline(UserInstanceRequest $request, User $by): void
    {
        DB::transaction(function () use ($request, $by) {
            $by = $this->lockedUser($by);
            Gate::forUser($by)->authorize('viewAny', User::class);
            $waiting = $this->lockedRequest($request);
            $user = $waiting->user ?? throw InstanceMembershipException::requestGone();
            if ($this->grantableRoles($by, $user) === []) {
                throw InstanceMembershipException::roleNotAllowed();
            }
            $waiting->update(['declined_at' => now(), 'decided_by' => $by->getKey()]);
        }, self::ATTEMPTS);

        Log::info('Application role request declined', ['request' => $request->getKey(), 'by' => $by->getKey()]);
    }

    /** @return list<Role> the roles the user could set by hand on an account of the lowest role, up to `invitation_max_role` */
    public function invitableRoles(User $by): array
    {
        $newcomer = new User(['role' => $this->lowestRole()]);

        return array_values(array_filter(
            $this->withinReach(Application::invitationRoles(), $by),
            fn ($role): bool => Gate::forUser($by)->allows('setRole', [$newcomer, $role->level()])
        ));
    }

    /** @return list<Role> */
    public function approvableRoles(User $by): array
    {
        return $this->withinReach(Application::roles(), $by);
    }

    /** @return list<Role> the roles the user could give this person by approving their request */
    public function grantableRoles(User $by, User $applicant): array
    {
        return array_values(array_filter(
            $this->approvableRoles($by),
            fn ($role): bool => Gate::forUser($by)->allows('setRole', [$applicant, $role->level()])
        ));
    }

    /**
     * @param  list<Role>  $roles
     * @return list<Role>
     */
    protected function withinReach(array $roles, User $by): array
    {
        if (! $by->can('viewAny', User::class)) {
            return [];
        }

        return array_values(array_filter($roles, fn ($role): bool => $by->isAdmin() || $role->level() <= $by->role->level()));
    }

    /** @return Role|null the invitation's role lowered to what its inviter holds and an invitation may carry today */
    public function redeemableRole(UserInstanceInvitation $invitation): ?BackedEnum
    {
        $inviter = $invitation->inviter;
        if ($inviter === null) {
            return null;
        }

        $roles = array_filter(
            $this->invitableRoles($inviter),
            fn ($role): bool => $role->level() <= $invitation->role->level()
        );

        return $roles === [] ? null : end($roles);
    }

    /**
     * Getting a role this way never moves anyone down.
     *
     * @param  Role  $role
     * @return bool whether the role rose
     */
    protected function grant(User $user, BackedEnum $role): bool
    {
        if ($user->role->level() >= $role->level()) {
            return false;
        }

        return $user->update(['role' => $role]);
    }

    /** @return Role */
    protected function lowestRole(): BackedEnum
    {
        $roles = User::roles()::cases();
        usort($roles, fn ($a, $b): int => $a->level() <=> $b->level());

        return $roles[0];
    }

    /** @return User the account as stored now, read under its lock */
    protected function lockedUser(User $user): User
    {
        /** @var User */
        return User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
    }

    protected function lockedRequest(UserInstanceRequest $request): UserInstanceRequest
    {
        return UserInstanceRequest::query()
            ->forApplication()
            ->whereKey($request->getKey())
            ->pending()
            ->lockForUpdate()
            ->first() ?? throw InstanceMembershipException::requestGone();
    }

    /** @return list<User> who decides a request: the managers, or the administrators while there is none */
    protected function deciders(): array
    {
        $managerRoles = array_values(array_filter(
            Application::roles(),
            fn ($role): bool => $role->level() >= User::MANAGER_LEVEL
        ));
        $managers = User::query()->whereIn('role', $managerRoles)->get()->all();

        return $managers === [] ? $this->administrators() : array_values($managers);
    }
}
