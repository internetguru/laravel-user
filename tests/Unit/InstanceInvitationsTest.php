<?php

namespace Tests\Unit;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use InternetGuru\LaravelUser\Enums\Role;
use InternetGuru\LaravelUser\Exceptions\InstanceMembershipException;
use InternetGuru\LaravelUser\Models\UserInstanceInvitation;
use InternetGuru\LaravelUser\Notifications\InstanceInvitationAcceptedNotification;
use InternetGuru\LaravelUser\Notifications\InstanceInvitationNotification;
use Tests\InstanceTestCase;

class InstanceInvitationsTest extends InstanceTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    private function token(string $url): string
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        return $query['token'];
    }

    public function test_an_invitation_keeps_only_the_hash_of_its_secret_and_mails_the_link()
    {
        // The mail footer reads the application's version
        Storage::fake('root')->put('VERSION', '1.0.0');
        $team = $this->team();
        $manager = $this->member($team, Role::MANAGER);

        [$invitation, $url] = $this->memberships()->invite($team, 'New.Person@Example.com', Role::OPERATOR, $manager);
        $token = $this->token($url);

        $this->assertSame(48, strlen($token));
        $this->assertSame(hash('sha256', $token), $invitation->token_hash);
        $this->assertStringNotContainsString($token, json_encode(DB::table('user_instance_invitations')->get()));
        $this->assertSame('new.person@example.com', $invitation->email);
        $this->assertTrue($invitation->expires_at->isFuture());

        Notification::assertSentOnDemand(InstanceInvitationNotification::class, function (InstanceInvitationNotification $notification, array $channels, object $notifiable) use ($url) {
            $mail = (string) $notification->toMail($notifiable)->render();

            return $notifiable->routes['mail'] === 'new.person@example.com'
                && $notification instanceof ShouldBeEncrypted
                && str_contains($mail, e($url))
                && str_contains($mail, 'Corner Bistro');
        });
    }

    public function test_the_mail_says_nothing_of_who_sent_the_invitation_beyond_the_name()
    {
        $team = $this->team();
        $manager = $this->member($team, Role::MANAGER);
        $this->actingAs($manager);

        $this->memberships()->invite($team, 'new@example.com', Role::OPERATOR, $manager);

        Notification::assertSentOnDemand(InstanceInvitationNotification::class, fn (InstanceInvitationNotification $notification) => $notification->ipAddress === null
            && $notification->userId === null
            && $notification->url === null);
    }

    public function test_one_address_and_one_instance_get_only_so_many_invitations_a_day()
    {
        config(['ig-user.instance_invitation_recipient_limit' => 2, 'ig-user.instance_invitation_instance_limit' => 4]);
        $team = $this->team();
        $other = $this->team('Other');
        $manager = $this->member($team, Role::MANAGER);
        $otherManager = $this->member($other, Role::MANAGER);
        $refused = function (callable $invite) {
            try {
                $invite();
                $this->fail('One invitation too many was sent.');
            } catch (InstanceMembershipException $e) {
                $this->assertSame(__('ig-user::instances.error.too-many-invitations'), $e->getMessage());
            }
        };

        // An address is counted over all instances
        $this->memberships()->invite($team, 'often@example.com', Role::OPERATOR, $manager);
        $this->memberships()->invite($other, 'often@example.com', Role::OPERATOR, $otherManager);
        $refused(fn () => $this->memberships()->invite($team, 'OFTEN@example.com', Role::OPERATOR, $manager));

        $this->memberships()->invite($team, 'second@example.com', Role::OPERATOR, $manager);
        $this->memberships()->invite($team, 'third@example.com', Role::OPERATOR, $manager);
        $this->memberships()->invite($team, 'fourth@example.com', Role::OPERATOR, $manager);
        $refused(fn () => $this->memberships()->invite($team, 'fifth@example.com', Role::OPERATOR, $manager));
        $this->memberships()->invite($other, 'fifth@example.com', Role::OPERATOR, $otherManager);

        $this->travel(25)->hours();
        $this->memberships()->invite($team, 'often@example.com', Role::OPERATOR, $manager);

        Notification::assertSentOnDemandTimes(InstanceInvitationNotification::class, 7);
    }

    public function test_a_demo_mails_invitations_only_to_its_own_accounts()
    {
        config(['app.demo' => true]);
        $team = $this->team();
        $manager = $this->member($team, Role::MANAGER);
        User::factory()->create(['email' => 'known@example.com']);

        [$invitation] = $this->memberships()->invite($team, 'stranger@example.com', Role::OPERATOR, $manager);
        Notification::assertNothingSent();
        $this->assertNotNull($invitation->id);

        $this->memberships()->invite($team, 'Known@example.com', Role::OPERATOR, $manager);
        Notification::assertSentOnDemandTimes(InstanceInvitationNotification::class, 1);
    }

    public function test_an_invitation_stays_under_the_configured_role()
    {
        $team = $this->team();
        $manager = $this->member($team, Role::MANAGER);

        $this->assertSame([Role::OPERATOR, Role::SUPERVISOR], $this->memberships()->invitableRoles($team, $manager));

        try {
            $this->memberships()->invite($team, 'boss@example.com', Role::MANAGER, $manager);
            $this->fail('An invitation carries a role above the configured one.');
        } catch (InstanceMembershipException) {
            $this->assertSame(0, UserInstanceInvitation::count());
        }

        config(['ig-user.instance_invitation_max_role' => 'operator']);
        $this->assertSame([Role::OPERATOR], $this->memberships()->invitableRoles($team, $manager));
    }

    public function test_an_application_may_let_a_manager_invite_a_manager_but_nobody_above_their_role()
    {
        config(['ig-user.instance_invitation_max_role' => 'manager']);
        $team = $this->team();
        $manager = $this->member($team, Role::MANAGER);
        $customer = $this->customer();

        $this->assertSame([Role::OPERATOR, Role::SUPERVISOR, Role::MANAGER], $this->memberships()->invitableRoles($team, $manager));
        [, $url] = $this->memberships()->invite($team, 'boss@example.com', Role::MANAGER, $manager);
        $this->memberships()->accept($this->token($url), $customer);
        $this->assertSame(Role::MANAGER, $this->membership($team, $customer)->role);

        $this->memberships()->changeRole($this->membership($team, $manager), Role::SUPERVISOR);
        $this->assertNotContains(Role::MANAGER, $this->memberships()->invitableRoles($team, $manager->fresh()));
    }

    public function test_only_who_the_policy_lets_invites()
    {
        $team = $this->team();
        $supervisor = $this->member($team, Role::SUPERVISOR);

        $this->expectException(AuthorizationException::class);
        $this->memberships()->invite($team, 'new@example.com', Role::OPERATOR, $supervisor);
    }

    public function test_whoever_opens_the_link_becomes_a_member_and_the_managers_learn_of_it()
    {
        $team = $this->team();
        $manager = $this->member($team, Role::MANAGER);
        [, $url] = $this->memberships()->invite($team, 'new@example.com', Role::SUPERVISOR, $manager);
        $someone = User::factory()->withRole(Role::CUSTOMER)->create(['email' => 'another@example.com']);

        $membership = $this->memberships()->accept($this->token($url), $someone);

        $this->assertSame(Role::SUPERVISOR, $membership->role);
        $this->assertSame(Role::SUPERVISOR, $someone->instanceRole($team));
        $this->assertSame(Role::CUSTOMER, $someone->refresh()->role);
        Notification::assertSentTo($manager, InstanceInvitationAcceptedNotification::class);
        Notification::assertNotSentTo($someone, InstanceInvitationAcceptedNotification::class);
    }

    public function test_the_link_works_once()
    {
        $team = $this->team();
        $manager = $this->member($team, Role::MANAGER);
        [, $url] = $this->memberships()->invite($team, 'new@example.com', Role::OPERATOR, $manager);
        $this->memberships()->accept($this->token($url), $this->customer());
        $second = $this->customer();

        try {
            $this->memberships()->accept($this->token($url), $second);
            $this->fail('The link worked twice.');
        } catch (InstanceMembershipException $e) {
            $this->assertSame(__('ig-user::instances.invitation.invalid'), $e->getMessage());
            $this->assertNull($second->instanceRole($team));
        }
    }

    public function test_an_expired_a_revoked_or_an_unknown_link_opens_nothing()
    {
        $team = $this->team();
        $manager = $this->member($team, Role::MANAGER);
        [$expired, $expiredUrl] = $this->memberships()->invite($team, 'late@example.com', Role::OPERATOR, $manager);
        [$revoked, $revokedUrl] = $this->memberships()->invite($team, 'gone@example.com', Role::OPERATOR, $manager);
        $this->memberships()->revoke($revoked, $manager);
        $expired->update(['expires_at' => now()->subMinute()]);
        $user = $this->customer();

        foreach ([$this->token($expiredUrl), $this->token($revokedUrl), str_repeat('a', 48), 'short'] as $token) {
            $this->assertNull($this->memberships()->findInvitation($token));
            try {
                $this->memberships()->accept($token, $user);
                $this->fail('A dead link opened.');
            } catch (InstanceMembershipException) {
                $this->assertNull($this->membership($team, $user));
            }
        }
    }

    public function test_inviting_the_same_address_again_leaves_one_working_link()
    {
        $team = $this->team();
        $manager = $this->member($team, Role::MANAGER);
        [, $firstUrl] = $this->memberships()->invite($team, 'new@example.com', Role::OPERATOR, $manager);
        [, $secondUrl] = $this->memberships()->invite($team, 'NEW@example.com', Role::SUPERVISOR, $manager);

        $this->assertNull($this->memberships()->findInvitation($this->token($firstUrl)));
        $this->assertNotNull($this->memberships()->findInvitation($this->token($secondUrl)));
    }

    public function test_the_role_follows_what_the_inviter_holds_when_the_link_is_opened()
    {
        $team = $this->team();
        $this->member($team, Role::MANAGER);
        $inviter = $this->member($team, Role::MANAGER);
        [, $url] = $this->memberships()->invite($team, 'new@example.com', Role::SUPERVISOR, $inviter);
        $user = $this->customer();

        // An inviter who may no longer invite: the link gives nothing
        $this->memberships()->changeRole($this->membership($team, $inviter), Role::OPERATOR);
        try {
            $this->memberships()->accept($this->token($url), $user);
            $this->fail('The link of a demoted inviter opened.');
        } catch (InstanceMembershipException) {
            $this->assertNull($this->membership($team, $user));
        }

        // A lower cap than when the invitation was made lowers the role
        $this->memberships()->changeRole($this->membership($team, $inviter), Role::MANAGER);
        config(['ig-user.instance_invitation_max_role' => 'operator']);

        $this->assertSame(Role::OPERATOR, $this->memberships()->accept($this->token($url), $user)->role);
    }

    public function test_the_link_of_a_deleted_inviter_opens_nothing()
    {
        $team = $this->team();
        $this->member($team, Role::MANAGER);
        $inviter = $this->member($team, Role::MANAGER);
        [, $url] = $this->memberships()->invite($team, 'new@example.com', Role::OPERATOR, $inviter);
        $inviter->delete();

        $this->expectException(InstanceMembershipException::class);
        $this->memberships()->accept($this->token($url), $this->customer());
    }

    public function test_a_member_is_never_moved_down_and_does_not_use_the_link_up()
    {
        $team = $this->team();
        $manager = $this->member($team, Role::MANAGER);
        $supervisor = $this->member($team, Role::SUPERVISOR);
        [, $url] = $this->memberships()->invite($team, 'new@example.com', Role::OPERATOR, $manager);

        foreach ([$manager, $supervisor] as $member) {
            try {
                $this->memberships()->accept($this->token($url), $member);
                $this->fail('A member used an invitation of a lower role.');
            } catch (InstanceMembershipException $e) {
                $this->assertSame(__('ig-user::instances.error.already-member', ['instance' => 'Corner Bistro']), $e->getMessage());
            }
        }

        $this->assertSame(Role::SUPERVISOR, $this->membership($team, $supervisor)->role);
        $this->assertNotNull($this->memberships()->findInvitation($this->token($url)));
    }

    public function test_a_member_in_a_lower_role_is_moved_up()
    {
        $team = $this->team();
        $manager = $this->member($team, Role::MANAGER);
        $operator = $this->member($team, Role::OPERATOR);
        [, $url] = $this->memberships()->invite($team, 'new@example.com', Role::SUPERVISOR, $manager);

        $this->memberships()->accept($this->token($url), $operator);

        $this->assertSame(Role::SUPERVISOR, $this->membership($team, $operator)->role);
    }

    public function test_in_a_demo_only_the_invited_account_redeems_the_invitation()
    {
        config(['app.demo' => true]);
        $team = $this->team();
        $manager = $this->member($team, Role::MANAGER);
        [$invitation, $url] = $this->memberships()->invite($team, 'invited@example.com', Role::OPERATOR, $manager);
        $other = User::factory()->withRole(Role::CUSTOMER)->create(['email' => 'other@example.com']);
        $invited = User::factory()->withRole(Role::CUSTOMER)->create(['email' => 'invited@example.com']);

        $this->assertFalse($this->memberships()->mayRedeem($invitation, $other));
        try {
            $this->memberships()->accept($this->token($url), $other);
            $this->fail('A demo account redeemed an invitation sent to someone else.');
        } catch (InstanceMembershipException $e) {
            $this->assertSame(__('ig-user::instances.invitation.demo'), $e->getMessage());
            $this->assertNull($this->membership($team, $other));
        }

        $this->memberships()->accept($this->token($url), $invited);

        $this->assertSame(Role::OPERATOR, $this->membership($team, $invited)->role);
    }
}
