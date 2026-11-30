<?php

namespace InternetGuru\LaravelUser\Support;

use App\Models\User;
use BackedEnum;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use InternetGuru\LaravelUser\Enums\Role;
use InternetGuru\LaravelUser\Exceptions\InstanceMembershipException;
use InternetGuru\LaravelUser\Models\UserInstanceInvitation;
use InternetGuru\LaravelUser\Models\UserInstanceRequest;
use InternetGuru\LaravelUser\Models\UserInstanceRole;
use InternetGuru\LaravelUser\Notifications\InstanceInvitationAcceptedNotification;
use InternetGuru\LaravelUser\Notifications\InstanceInvitationNotification;
use InternetGuru\LaravelUser\Notifications\InstanceRequestApprovedNotification;
use InternetGuru\LaravelUser\Notifications\InstanceRequestNotification;
use InvalidArgumentException;

/**
 * Every change of who is a member of an instance and in which role.
 *
 * Each change runs in a transaction that first locks the instance's own row, so two changes of
 * the same instance never run side by side, and then reads the members with a lock rather than
 * from what the request remembers. That is what keeps the rules true under concurrency: the
 * person acting still holds the role that lets them, and the last MANAGER stays.
 *
 * A change made on someone's behalf names them as `$by` and is checked against `UserInstancePolicy`
 * and the reach of their role. Without `$by` the application itself acts and only the last MANAGER
 * rule applies: that is how an instance gets its first MANAGER.
 */
class InstanceMemberships
{
    /**
     * Make a user a member, or raise their role. A member is never moved down by joining again.
     *
     * @param  Role  $role
     */
    public function add(Model $instance, User $user, BackedEnum $role, ?User $by = null): UserInstanceRole
    {
        $this->assertInstanceRole($role);

        return DB::transaction(function () use ($instance, $user, $role, $by) {
            $members = $this->lockedMembers($instance);

            if ($by !== null) {
                $this->authorize($by, 'manageMembers', $instance, $members);
                $this->assertWithinReach($by, $members, $role);
            }

            return $this->join($instance, $members, $user, $role, $by);
        });
    }

    /**
     * @param  Role  $role
     */
    public function changeRole(UserInstanceRole $membership, BackedEnum $role, ?User $by = null): UserInstanceRole
    {
        $this->assertInstanceRole($role);

        return DB::transaction(function () use ($membership, $role, $by) {
            $instance = $this->instanceOf($membership);
            $members = $this->lockedMembers($instance);
            $current = $members->get($membership->user_id) ?? throw InstanceMembershipException::notMember();

            if ($by !== null) {
                $this->authorize($by, 'manageMembers', $instance, $members);
                $this->assertWithinReach($by, $members, $current->role, $role);
            }

            if (Instances::isManager($current->role) && ! Instances::isManager($role)) {
                $this->assertNotLastManager($instance, $members, $current);
            }

            $current->update(['role' => $role, 'granted_by' => $by?->getKey() ?? $current->granted_by]);

            return $current;
        });
    }

    /**
     * Remove a member. Anyone may remove themselves; the last MANAGER stays whoever asks.
     */
    public function remove(UserInstanceRole $membership, ?User $by = null): void
    {
        DB::transaction(function () use ($membership, $by) {
            $instance = $this->instanceOf($membership);
            $members = $this->lockedMembers($instance);
            $current = $members->get($membership->user_id);

            if ($current === null) {
                return;
            }

            if ($by !== null && ! $by->is($current->user)) {
                $this->authorize($by, 'manageMembers', $instance, $members);
                $this->assertWithinReach($by, $members, $current->role);
            }

            if (Instances::isManager($current->role)) {
                $this->assertNotLastManager($instance, $members, $current);
            }

            $current->delete();
        });
    }

    /**
     * Ask to join an instance. Asking again while a request waits changes nothing.
     */
    public function request(Model $instance, User $user): UserInstanceRequest
    {
        [$request, $isNew, $managers] = DB::transaction(function () use ($instance, $user) {
            $members = $this->lockedMembers($instance);

            if ($members->has($user->getKey())) {
                throw InstanceMembershipException::alreadyMember($instance);
            }

            $request = UserInstanceRequest::query()
                ->forInstance($instance)
                ->where('user_id', $user->getKey())
                ->lockForUpdate()
                ->first();

            if ($request !== null && $request->declined_at === null) {
                return [$request, false, []];
            }

            if ($request !== null) {
                $retryDays = (int) config('ig-user.instance_request_retry_days', 7);
                if ($request->declined_at->copy()->addDays($retryDays)->isFuture()) {
                    throw InstanceMembershipException::requestTooSoon($instance);
                }
                $request->delete();
            }

            $request = UserInstanceRequest::create([
                'instance_type' => Instances::alias($instance),
                'instance_id' => $instance->getKey(),
                'user_id' => $user->getKey(),
            ]);

            return [$request, true, $this->managers($members)];
        });

        if ($isNew) {
            Log::info('Instance join requested', $this->logContext($instance, $user));
            foreach ($managers as $manager) {
                $manager->notify($this->localized(new InstanceRequestNotification($instance, $user), $manager));
            }
        }

        return $request;
    }

    /**
     * Confirm a request in a role below MANAGER. The approver's own role is read again here, so a
     * manager demoted a moment ago approves nothing.
     *
     * @param  Role  $role
     */
    public function approve(UserInstanceRequest $request, BackedEnum $role, User $by): UserInstanceRole
    {
        [$membership, $instance] = DB::transaction(function () use ($request, $role, $by) {
            $instance = $this->instanceOf($request);
            $members = $this->lockedMembers($instance);
            $waiting = $this->lockedRequest($request);

            $this->authorize($by, 'manageMembers', $instance, $members);

            if (! in_array($role, Instances::joinRoles(), true)) {
                throw InstanceMembershipException::roleNotAllowed();
            }
            $this->assertWithinReach($by, $members, $role);

            $user = $waiting->user ?? throw InstanceMembershipException::requestGone();
            $membership = $this->join($instance, $members, $user, $role, $by);
            $waiting->delete();

            return [$membership, $instance];
        });

        $user = $membership->user;
        if ($user !== null) {
            $user->notify($this->localized(new InstanceRequestApprovedNotification($instance, $membership->role), $user));
        }

        return $membership;
    }

    public function decline(UserInstanceRequest $request, User $by): void
    {
        DB::transaction(function () use ($request, $by) {
            $instance = $this->instanceOf($request);
            $members = $this->lockedMembers($instance);
            $waiting = $this->lockedRequest($request);

            $this->authorize($by, 'manageMembers', $instance, $members);

            $waiting->update(['declined_at' => now(), 'decided_by' => $by->getKey()]);
        });
    }

    /**
     * Invite an e-mail address to an instance in a role. An earlier invitation of the same address
     * that still waits is revoked, so one address holds one working link.
     *
     * The link is returned and e-mailed here and nowhere else: only the hash of its secret is kept.
     *
     * @param  Role  $role
     * @return array{0: UserInstanceInvitation, 1: string}
     */
    public function invite(Model $instance, string $email, BackedEnum $role, User $by): array
    {
        $token = Str::random(UserInstanceInvitation::TOKEN_LENGTH);
        $url = route('instances.invitation.show', ['token' => $token]);

        $invitation = DB::transaction(function () use ($instance, $email, $role, $by, $token) {
            $members = $this->lockedMembers($instance);

            $this->authorize($by, 'invite', $instance, $members);

            if (! in_array($role, $this->invitableRoles($instance, $by), true)) {
                throw InstanceMembershipException::roleNotAllowed();
            }

            UserInstanceInvitation::query()
                ->forInstance($instance)
                ->pending()
                ->where('email', Str::lower($email))
                ->update(['revoked_at' => now()]);

            return UserInstanceInvitation::create([
                'instance_type' => Instances::alias($instance),
                'instance_id' => $instance->getKey(),
                'email' => $email,
                'role' => $role,
                'token_hash' => UserInstanceInvitation::hashToken($token),
                'invited_by' => $by->getKey(),
                'expires_at' => now()->addDays((int) config('ig-user.instance_invitation_days', 7)),
            ]);
        });

        Log::info('Instance invitation sent', ['invitation' => $invitation->getKey()] + $this->logContext($instance, $by));
        $notification = new InstanceInvitationNotification($instance, $invitation->role, $by->name, $url, $invitation->expires_at);
        Notification::route('mail', $invitation->email)->notify($notification->locale(app()->getLocale()));

        return [$invitation, $url];
    }

    public function revoke(UserInstanceInvitation $invitation, User $by): void
    {
        DB::transaction(function () use ($invitation, $by) {
            $instance = $this->instanceOf($invitation);
            $members = $this->lockedMembers($instance);

            $this->authorize($by, 'invite', $instance, $members);

            UserInstanceInvitation::query()
                ->whereKey($invitation->getKey())
                ->pending()
                ->update(['revoked_at' => now()]);
        });
    }

    /**
     * The invitation a link's secret opens, while it can still be accepted.
     */
    public function findInvitation(string $token): ?UserInstanceInvitation
    {
        if (strlen($token) !== UserInstanceInvitation::TOKEN_LENGTH) {
            return null;
        }

        return UserInstanceInvitation::query()
            ->where('token_hash', UserInstanceInvitation::hashToken($token))
            ->pending()
            ->first();
    }

    /**
     * Whether this account may redeem the invitation at all. A demo signs anyone in as anyone, so
     * there the invitation belongs only to the account of the address it was sent to.
     */
    public function mayRedeem(UserInstanceInvitation $invitation, User $user): bool
    {
        return ! config('app.demo') || Str::lower((string) $user->email) === $invitation->email;
    }

    /**
     * Use an invitation up and make the user a member.
     *
     * The secret is consumed by one conditional update, so of two people opening the link at once
     * only one joins. The role is the invitation's, lowered to what the inviter holds now and to
     * what an invitation may carry now. A member who already holds that much keeps their role and
     * the link stays usable.
     */
    public function accept(string $token, User $user): UserInstanceRole
    {
        [$membership, $instance, $managers] = DB::transaction(function () use ($token, $user) {
            $invitation = $this->findInvitation($token) ?? throw InstanceMembershipException::invitationInvalid();
            $instance = $invitation->resolveInstance() ?? throw InstanceMembershipException::invitationInvalid();
            $members = $this->lockedMembers($instance);
            $role = $this->redeemableRole($invitation, $instance, $members) ?? throw InstanceMembershipException::invitationInvalid();

            if (! $this->mayRedeem($invitation, $user)) {
                throw InstanceMembershipException::invitationInDemo();
            }

            $current = $members->get($user->getKey());
            if ($current !== null && $current->role->level() >= $role->level()) {
                throw InstanceMembershipException::alreadyMember($instance);
            }

            $consumed = UserInstanceInvitation::query()
                ->whereKey($invitation->getKey())
                ->pending()
                ->update(['accepted_at' => now(), 'accepted_by' => $user->getKey()]);

            if ($consumed !== 1) {
                throw InstanceMembershipException::invitationInvalid();
            }

            $membership = $this->join($instance, $members, $user, $role, $invitation->inviter);

            return [$membership, $instance, $this->managers($members)];
        });

        Log::info('Instance invitation accepted', $this->logContext($instance, $user));
        foreach ($managers as $manager) {
            if (! $manager->is($user)) {
                $manager->notify($this->localized(new InstanceInvitationAcceptedNotification($instance, $user, $membership->role), $manager));
            }
        }

        return $membership;
    }

    /**
     * Roles the user may give a member of the instance: up to their own, every one for an
     * administrator of the application.
     *
     * @return list<Role>
     */
    public function assignableRoles(Model $instance, User $by): array
    {
        return $this->withinReach(Instances::roles(), $instance, $by);
    }

    /**
     * Roles the user may confirm a request to join in.
     *
     * @return list<Role>
     */
    public function approvableRoles(Model $instance, User $by): array
    {
        return $this->withinReach(Instances::joinRoles(), $instance, $by);
    }

    /**
     * Roles the user may invite someone in.
     *
     * @return list<Role>
     */
    public function invitableRoles(Model $instance, User $by): array
    {
        return $this->withinReach(Instances::invitationRoles(), $instance, $by);
    }

    /**
     * @param  list<Role>  $roles
     * @return list<Role>
     */
    protected function withinReach(array $roles, Model $instance, User $by): array
    {
        if ($by->isAdmin()) {
            return $roles;
        }

        $level = app(InstanceContext::class)->role($by, $instance)?->level() ?? 0;

        return array_values(array_filter($roles, fn ($role): bool => $role->level() <= $level));
    }

    /**
     * The role an invitation gives today, or null when it gives none: the inviter is gone or may
     * no longer invite, or the role is out of what an invitation may carry.
     *
     * @param  Collection<int, UserInstanceRole>  $members
     * @return Role|null
     */
    protected function redeemableRole(UserInstanceInvitation $invitation, Model $instance, Collection $members): ?BackedEnum
    {
        $inviter = $invitation->inviter;
        if ($inviter === null) {
            return null;
        }

        try {
            $this->authorize($inviter, 'invite', $instance, $members);
        } catch (AuthorizationException) {
            return null;
        }

        $level = $invitation->role->level();
        if (! $inviter->isAdmin()) {
            $level = min($level, $members->get($inviter->getKey())?->role->level() ?? 0);
        }

        $roles = array_filter(Instances::invitationRoles(), fn ($role): bool => $role->level() <= $level);

        return $roles === [] ? null : end($roles);
    }

    /**
     * @param  Collection<int, UserInstanceRole>  $members
     * @param  Role  $role
     */
    protected function join(Model $instance, Collection $members, User $user, BackedEnum $role, ?User $by): UserInstanceRole
    {
        $current = $members->get($user->getKey());

        if ($current === null) {
            return UserInstanceRole::create([
                'instance_type' => Instances::alias($instance),
                'instance_id' => $instance->getKey(),
                'user_id' => $user->getKey(),
                'role' => $role,
                'granted_by' => $by?->getKey(),
            ]);
        }

        if ($current->role->level() < $role->level()) {
            $current->update(['role' => $role, 'granted_by' => $by?->getKey()]);
        }

        return $current;
    }

    /**
     * Lock the instance and read its members as they are stored now, keyed by user.
     *
     * The instance's own row is the lock every change of its members takes first. The members are
     * then read with a lock as well: a locking read sees what is committed, where a plain one
     * would repeat the snapshot of a transaction the caller may have opened earlier.
     *
     * @return Collection<int, UserInstanceRole>
     */
    protected function lockedMembers(Model $instance): Collection
    {
        $instance->newQueryWithoutScopes()->whereKey($instance->getKey())->lockForUpdate()->first()
            ?? throw new InvalidArgumentException('The instance is not stored.');

        return UserInstanceRole::query()
            ->forInstance($instance)
            ->with('user')
            ->lockForUpdate()
            ->get()
            ->keyBy('user_id');
    }

    protected function lockedRequest(UserInstanceRequest $request): UserInstanceRequest
    {
        return UserInstanceRequest::query()
            ->whereKey($request->getKey())
            ->pending()
            ->lockForUpdate()
            ->first() ?? throw InstanceMembershipException::requestGone();
    }

    /**
     * Ask the policy again, with the role the person holds now instead of the one the request
     * remembers.
     *
     * @param  Collection<int, UserInstanceRole>  $members
     *
     * @throws AuthorizationException
     */
    protected function authorize(User $by, string $ability, Model $instance, Collection $members): void
    {
        app(InstanceContext::class)->prime($by, $instance, $members->get($by->getKey())?->role);

        Gate::forUser($by)->authorize($ability, [UserInstanceRole::class, $instance]);
    }

    /**
     * Nobody touches a role above their own, apart from an administrator of the application: a
     * MANAGER is therefore made only by a MANAGER.
     *
     * @param  Collection<int, UserInstanceRole>  $members
     * @param  Role  ...$roles
     */
    protected function assertWithinReach(User $by, Collection $members, BackedEnum ...$roles): void
    {
        if ($by->isAdmin()) {
            return;
        }

        $level = $members->get($by->getKey())?->role->level() ?? 0;

        foreach ($roles as $role) {
            if ($role->level() > $level) {
                throw InstanceMembershipException::roleNotAllowed();
            }
        }
    }

    /**
     * @param  Collection<int, UserInstanceRole>  $members
     */
    protected function assertNotLastManager(Model $instance, Collection $members, UserInstanceRole $leaving): void
    {
        $others = $members->filter(
            fn (UserInstanceRole $member): bool => ! $member->is($leaving) && Instances::isManager($member->role)
        );

        if ($others->isEmpty()) {
            throw InstanceMembershipException::lastManager($instance);
        }
    }

    /**
     * @param  Role  $role
     */
    protected function assertInstanceRole(BackedEnum $role): void
    {
        if (! in_array($role, Instances::roles(), true)) {
            throw InstanceMembershipException::roleNotAllowed();
        }
    }

    /**
     * @param  Collection<int, UserInstanceRole>  $members
     * @return list<User>
     */
    protected function managers(Collection $members): array
    {
        return array_values($members
            ->filter(fn (UserInstanceRole $member): bool => Instances::isManager($member->role))
            ->map(fn (UserInstanceRole $member): ?User => $member->user)
            ->filter()
            ->all());
    }

    protected function instanceOf(UserInstanceRole|UserInstanceRequest|UserInstanceInvitation $row): Model
    {
        return $row->resolveInstance() ?? throw new InvalidArgumentException('The instance is gone.');
    }

    /**
     * @template TNotification of \Illuminate\Notifications\Notification
     *
     * @param  TNotification  $notification
     * @return TNotification
     */
    protected function localized(object $notification, User $recipient): object
    {
        return $notification->locale($recipient->preferredLocale() ?? app()->getLocale());
    }

    /**
     * @return array<string, mixed>
     */
    protected function logContext(Model $instance, User $user): array
    {
        return [
            'instance_type' => Instances::alias($instance),
            'instance' => $instance->getKey(),
            'user' => $user->getKey(),
        ];
    }
}
