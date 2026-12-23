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
use SensitiveParameter;

/** Every change of an instance's members; without `$by` the application itself acts and only the last MANAGER rule applies. */
class InstanceMemberships extends Memberships
{
    /** @param  Role  $role */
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
        }, self::ATTEMPTS);
    }

    /** @param  Role  $role */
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
        }, self::ATTEMPTS);
    }

    public function remove(UserInstanceRole $membership, ?User $by = null): void
    {
        DB::transaction(function () use ($membership, $by) {
            $instance = $this->instanceOf($membership);
            $members = $this->lockedMembers($instance);
            $current = $members->get($membership->user_id);

            if ($current === null) {
                return;
            }

            // Anyone may leave; removing someone else is the policy's to allow
            if ($by !== null && ! $by->is($current->user)) {
                $this->authorize($by, 'manageMembers', $instance, $members);
                $this->assertWithinReach($by, $members, $current->role);
            }

            if (Instances::isManager($current->role)) {
                $this->assertNotLastManager($instance, $members, $current);
            }

            $current->delete();
        }, self::ATTEMPTS);
    }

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

            if ($request?->isPending()) {
                return [$request, false, []];
            }

            $this->assertMayAskAgain($instance, $request);
            $this->assertFewWaitingRequests($user);
            $request?->delete();

            $request = UserInstanceRequest::create([
                'instance_type' => Instances::alias($instance),
                'instance_id' => $instance->getKey(),
                'user_id' => $user->getKey(),
            ]);

            return [$request, true, $this->managers($members)];
        }, self::ATTEMPTS);

        if ($isNew) {
            Log::info('Instance join requested', $this->logContext($instance, $user));
            // Without a manager nobody in the instance could confirm the request
            foreach ($managers === [] ? $this->administrators() : $managers as $recipient) {
                $recipient->notify($this->localized(new InstanceRequestNotification($instance, $user), $recipient));
            }
        }

        return $request;
    }

    public function hasManager(Model $instance): bool
    {
        return UserInstanceRole::query()->forInstance($instance)->get()
            ->contains(fn (UserInstanceRole $member): bool => Instances::isManager($member->role));
    }

    /** @param  Role  $role */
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

            return [$this->join($instance, $members, $user, $role, $by), $instance];
        }, self::ATTEMPTS);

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
        }, self::ATTEMPTS);
    }

    /**
     * @param  Role  $role
     * @return array{0: UserInstanceInvitation, 1: string} the invitation and its link, which is not kept anywhere
     */
    public function invite(Model $instance, string $email, BackedEnum $role, User $by): array
    {
        [$token, $url] = $this->newLink();

        $invitation = DB::transaction(function () use ($instance, $email, $role, $by, $token) {
            $members = $this->lockedMembers($instance);

            $this->authorize($by, 'invite', $instance, $members);

            if (! in_array($role, $this->invitableRoles($instance, $by), true)) {
                throw InstanceMembershipException::roleNotAllowed();
            }

            $this->assertFewInvitations($instance, $email);
            $days = (int) config('ig-user.instance_invitation_days', 7);

            return $this->storeInvitation(Instances::alias($instance), $instance->getKey(), $email, $role, $by, $token, $days);
        }, self::ATTEMPTS);

        Log::info('Instance invitation made', ['invitation' => $invitation->getKey()] + $this->logContext($instance, $by));
        if ($this->mailsInvitationTo($invitation->email)) {
            $notification = new InstanceInvitationNotification($instance, $invitation->role, $by->name, $url, $invitation->expires_at);
            Notification::route('mail', $invitation->email)->notify($notification->locale(app()->getLocale()));
        }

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
        }, self::ATTEMPTS);
    }

    public function accept(#[SensitiveParameter] string $token, User $user): UserInstanceRole
    {
        [$membership, $instance, $managers] = DB::transaction(function () use ($token, $user) {
            $invitation = $this->findInvitation($token) ?? throw InstanceMembershipException::invitationInvalid();
            $instance = $invitation->resolveInstance() ?? throw InstanceMembershipException::invitationInvalid();
            $members = $this->lockedMembers($instance);
            $role = $this->redeemableRole($invitation, $instance, $members) ?? throw InstanceMembershipException::invitationInvalid();

            if (! $this->mayRedeem($invitation, $user)) {
                throw InstanceMembershipException::invitationInDemo();
            }

            // A member who already holds that much keeps the role, and the link stays usable
            $current = $members->get($user->getKey());
            if ($current !== null && $current->role->level() >= $role->level()) {
                throw InstanceMembershipException::alreadyMember($instance);
            }

            $this->consume($invitation, $user);

            $membership = $this->join($instance, $members, $user, $role, $invitation->inviter);

            return [$membership, $instance, $this->managers($members)];
        }, self::ATTEMPTS);

        Log::info('Instance invitation accepted', $this->logContext($instance, $user));
        foreach ($managers as $manager) {
            if (! $manager->is($user)) {
                $manager->notify($this->localized(new InstanceInvitationAcceptedNotification($instance, $user, $membership->role), $manager));
            }
        }

        return $membership;
    }

    /** @return list<Role> */
    public function assignableRoles(Model $instance, User $by): array
    {
        return $this->withinReach(Instances::roles(), $instance, $by);
    }

    /** @return list<Role> */
    public function approvableRoles(Model $instance, User $by): array
    {
        return $this->withinReach(Instances::joinRoles(), $instance, $by);
    }

    /** @return list<Role> */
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
     * @param  Collection<int, UserInstanceRole>  $members
     * @return Role|null the invitation's role lowered to what its inviter holds and an invitation may carry today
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
        UserInstanceRequest::query()->forInstance($instance)->where('user_id', $user->getKey())->delete();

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

        // Joining again never moves a member down
        if ($current->role->level() < $role->level()) {
            $current->update(['role' => $role, 'granted_by' => $by?->getKey()]);
        }

        return $current;
    }

    /** @return Collection<int, UserInstanceRole> the members as stored now, keyed by user, read under the instance's lock */
    protected function lockedMembers(Model $instance): Collection
    {
        $instance->newQueryWithoutScopes()->whereKey($instance->getKey())->lockForUpdate()->first()
            ?? throw new InvalidArgumentException('The instance is not stored.');

        // A locking read sees what is committed, where a plain one repeats the snapshot of a caller's transaction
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
     * @param  Collection<int, UserInstanceRole>  $members
     *
     * @throws AuthorizationException
     */
    protected function authorize(User $by, string $ability, Model $instance, Collection $members): void
    {
        // The policy answers from the role held now, not from the one the request remembers
        app(InstanceContext::class)->prime($by, $instance, $members->get($by->getKey())?->role);

        Gate::forUser($by)->authorize($ability, [UserInstanceRole::class, $instance]);
    }

    /**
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

    /** @param  Collection<int, UserInstanceRole>  $members */
    protected function assertNotLastManager(Model $instance, Collection $members, UserInstanceRole $leaving): void
    {
        $others = $members->filter(
            fn (UserInstanceRole $member): bool => ! $member->is($leaving) && Instances::isManager($member->role)
        );

        if ($others->isEmpty()) {
            throw InstanceMembershipException::lastManager($instance);
        }
    }

    /** @param  Role  $role */
    protected function assertInstanceRole(BackedEnum $role): void
    {
        if (! in_array($role, Instances::roles(), true)) {
            throw InstanceMembershipException::roleNotAllowed();
        }
    }

    protected function assertMayAskAgain(Model $instance, ?UserInstanceRequest $earlier): void
    {
        if ($this->askedTooSoon($earlier)) {
            throw InstanceMembershipException::requestTooSoon($instance);
        }
    }

    protected function assertFewInvitations(Model $instance, string $email): void
    {
        $this->assertFewInvitationsTo(Instances::alias($instance), $instance->getKey(), $email);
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

    /** @return array<string, mixed> */
    protected function logContext(Model $instance, User $user): array
    {
        return [
            'instance_type' => Instances::alias($instance),
            'instance' => $instance->getKey(),
            'user' => $user->getKey(),
        ];
    }
}
