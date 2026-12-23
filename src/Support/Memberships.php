<?php

namespace InternetGuru\LaravelUser\Support;

use App\Models\User;
use BackedEnum;
use Illuminate\Support\Str;
use InternetGuru\LaravelUser\Enums\Role;
use InternetGuru\LaravelUser\Exceptions\InstanceMembershipException;
use InternetGuru\LaravelUser\Models\UserInstanceInvitation;
use InternetGuru\LaravelUser\Models\UserInstanceRequest;
use InternetGuru\LaravelUser\Notifications\InstanceNotification;
use SensitiveParameter;

/** What invitations and requests share, whether they lead into an instance or into the whole application. */
abstract class Memberships
{
    /** A transaction that lost a deadlock on its lock is tried again */
    protected const ATTEMPTS = 3;

    /** A demo is open to anyone, so it mails invitations only to the addresses of its own accounts. */
    public function mailsInvitationTo(string $email): bool
    {
        return ! config('app.demo') || User::query()->where('email', Str::lower($email))->exists();
    }

    public function findInvitation(#[SensitiveParameter] string $token): ?UserInstanceInvitation
    {
        if (strlen($token) !== UserInstanceInvitation::TOKEN_LENGTH) {
            return null;
        }

        return UserInstanceInvitation::query()
            ->where('token_hash', UserInstanceInvitation::hashToken($token))
            ->pending()
            ->first();
    }

    /** A demo signs anyone in as anyone, so there an invitation belongs only to the account of its address. */
    public function mayRedeem(UserInstanceInvitation $invitation, User $user): bool
    {
        return ! config('app.demo') || Str::lower((string) $user->email) === $invitation->email;
    }

    /** @return array{0: string, 1: string} a new secret and the link that carries it, which is not kept anywhere */
    protected function newLink(): array
    {
        $token = Str::random(UserInstanceInvitation::TOKEN_LENGTH);

        return [$token, route('instances.invitation.show', ['token' => $token])];
    }

    /** @param  Role  $role */
    protected function storeInvitation(string $type, int|string $key, string $email, BackedEnum $role, User $by, #[SensitiveParameter] string $token, int $days): UserInstanceInvitation
    {
        // One address holds one working link
        UserInstanceInvitation::query()
            ->forTarget($type, $key)
            ->pending()
            ->where('email', Str::lower($email))
            ->update(['revoked_at' => now()]);

        return UserInstanceInvitation::create([
            'instance_type' => $type,
            'instance_id' => $key,
            'email' => $email,
            'role' => $role,
            'token_hash' => UserInstanceInvitation::hashToken($token),
            'invited_by' => $by->getKey(),
            'expires_at' => now()->addDays($days),
        ]);
    }

    /** One conditional update, so of two people opening the link at once only one gets in. */
    protected function consume(UserInstanceInvitation $invitation, User $user): void
    {
        $consumed = UserInstanceInvitation::query()
            ->whereKey($invitation->getKey())
            ->pending()
            ->update(['accepted_at' => now(), 'accepted_by' => $user->getKey()]);

        if ($consumed !== 1) {
            throw InstanceMembershipException::invitationInvalid();
        }
    }

    protected function askedTooSoon(?UserInstanceRequest $earlier): bool
    {
        $retryDays = (int) config('ig-user.instance_request_retry_days', 7);

        return $earlier?->declined_at?->copy()->addDays($retryDays)->isFuture() === true;
    }

    protected function assertFewWaitingRequests(User $user): void
    {
        $waiting = UserInstanceRequest::query()->pending()->where('user_id', $user->getKey())->count();

        if ($this->reached('instance_request_max_waiting', 3, $waiting)) {
            throw InstanceMembershipException::tooManyRequests();
        }
    }

    protected function assertFewInvitationsTo(string $type, int|string $key, string $email): void
    {
        $today = UserInstanceInvitation::query()->where('created_at', '>', now()->subDay());
        $toAddress = (clone $today)->where('email', Str::lower($email))->count();
        $fromTarget = (clone $today)->forTarget($type, $key)->count();

        if ($this->reached('instance_invitation_recipient_limit', 3, $toAddress)
            || $this->reached('instance_invitation_instance_limit', 20, $fromTarget)) {
            throw InstanceMembershipException::tooManyInvitations();
        }
    }

    protected function reached(string $limitKey, int $default, int $count): bool
    {
        $limit = (int) config("ig-user.$limitKey", $default);

        return $limit > 0 && $count >= $limit;
    }

    /** @return list<User> */
    protected function administrators(): array
    {
        return array_values(User::query()->where('role', User::roles()::ADMIN)->get()->all());
    }

    /**
     * @template TNotification of InstanceNotification
     *
     * @param  TNotification  $notification
     * @return TNotification
     */
    protected function localized(InstanceNotification $notification, User $recipient): InstanceNotification
    {
        return $notification->locale($recipient->preferredLocale() ?? app()->getLocale());
    }
}
