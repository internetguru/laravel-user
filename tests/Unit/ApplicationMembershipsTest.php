<?php

namespace Tests\Unit;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use InternetGuru\LaravelUser\Enums\Role;
use InternetGuru\LaravelUser\Exceptions\InstanceMembershipException;
use InternetGuru\LaravelUser\Models\UserInstanceRequest;
use InternetGuru\LaravelUser\Notifications\InstanceInvitationAcceptedNotification;
use InternetGuru\LaravelUser\Notifications\InstanceInvitationNotification;
use InternetGuru\LaravelUser\Notifications\InstanceRequestApprovedNotification;
use InternetGuru\LaravelUser\Notifications\InstanceRequestNotification;
use Tests\ApplicationTestCase;
use Tests\Concerns\StrictRolePolicy;

class ApplicationMembershipsTest extends ApplicationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    public function test_an_invitation_to_the_application_is_mailed_with_its_name_and_keeps_only_the_hash()
    {
        Storage::fake('root')->put('VERSION', '1.0.0');
        $manager = $this->user(Role::MANAGER);

        [$invitation, $url] = $this->memberships()->invite('New@Example.com', Role::OPERATOR, $manager);

        $this->assertTrue($invitation->isForApplication());
        $this->assertNull($invitation->resolveInstance());
        $this->assertSame(hash('sha256', $this->token($url)), $invitation->token_hash);
        Notification::assertSentOnDemand(InstanceInvitationNotification::class, function (InstanceInvitationNotification $notification, array $channels, object $notifiable) {
            $mail = (string) $notification->toMail($notifiable)->render();

            return $notifiable->routes['mail'] === 'new@example.com' && str_contains($mail, 'Corner Bistro') && str_contains($mail, 'Operator');
        });
    }

    public function test_only_who_may_list_the_users_invites_and_never_above_their_role_or_the_configured_one()
    {
        $manager = $this->user(Role::MANAGER);
        $admin = $this->user(Role::ADMIN);

        $this->assertSame([Role::OPERATOR, Role::SUPERVISOR], $this->memberships()->invitableRoles($manager));
        $this->assertSame([], $this->memberships()->invitableRoles($this->user(Role::SUPERVISOR)));

        config(['ig-user.invitation_max_role' => 'admin']);
        $this->assertSame([Role::OPERATOR, Role::SUPERVISOR, Role::MANAGER], $this->memberships()->invitableRoles($manager));
        $this->assertSame([Role::OPERATOR, Role::SUPERVISOR, Role::MANAGER], $this->memberships()->invitableRoles($admin));

        $this->expectException(AuthorizationException::class);
        $this->memberships()->invite('new@example.com', Role::OPERATOR, $this->user(Role::SUPERVISOR));
    }

    public function test_an_invitation_above_the_allowed_roles_is_refused()
    {
        $this->expectException(InstanceMembershipException::class);
        $this->memberships()->invite('new@example.com', Role::MANAGER, $this->user(Role::MANAGER));
    }

    public function test_accepting_gives_the_role_once_and_tells_the_inviter()
    {
        $manager = $this->user(Role::MANAGER);
        $customer = $this->user(Role::CUSTOMER);
        [$invitation, $url] = $this->memberships()->invite('new@example.com', Role::SUPERVISOR, $manager);

        $this->memberships()->accept($this->token($url), $customer);

        $this->assertSame(Role::SUPERVISOR, $customer->fresh()->role);
        $this->assertNotNull($invitation->fresh()->accepted_at);
        Notification::assertSentTo($manager, InstanceInvitationAcceptedNotification::class);

        $this->expectException(InstanceMembershipException::class);
        $this->memberships()->accept($this->token($url), $this->user(Role::CUSTOMER));
    }

    public function test_accepting_never_lowers_a_role_and_keeps_the_link_usable()
    {
        [$invitation, $url] = $this->memberships()->invite('new@example.com', Role::OPERATOR, $this->user(Role::MANAGER));
        $supervisor = $this->user(Role::SUPERVISOR);

        try {
            $this->memberships()->accept($this->token($url), $supervisor);
            $this->fail('A role was lowered.');
        } catch (InstanceMembershipException) {
        }

        $this->assertSame(Role::SUPERVISOR, $supervisor->fresh()->role);
        $this->assertNull($invitation->fresh()->accepted_at);
    }

    public function test_an_invitation_gives_no_more_than_its_inviter_holds_when_it_is_accepted()
    {
        $manager = $this->user(Role::MANAGER);
        [, $url] = $this->memberships()->invite('new@example.com', Role::SUPERVISOR, $manager);
        $manager->update(['role' => Role::CUSTOMER]);

        $this->expectException(InstanceMembershipException::class);
        $this->memberships()->accept($this->token($url), $this->user(Role::CUSTOMER));
    }

    public function test_a_request_goes_to_the_managers_and_an_approval_gives_the_role()
    {
        $manager = $this->user(Role::MANAGER);
        $customer = $this->user(Role::CUSTOMER);

        $request = $this->memberships()->request($customer);
        $this->assertSame($request->getKey(), $this->memberships()->request($customer)->getKey());
        Notification::assertSentTo($manager, InstanceRequestNotification::class);

        $this->memberships()->approve($request, Role::SUPERVISOR, $manager);

        $this->assertSame(Role::SUPERVISOR, $customer->fresh()->role);
        $this->assertSame(0, UserInstanceRequest::query()->count());
        Notification::assertSentTo($customer, InstanceRequestApprovedNotification::class);
    }

    public function test_a_request_without_a_manager_goes_to_the_administrators()
    {
        $admin = $this->user(Role::ADMIN);

        $this->memberships()->request($this->user(Role::CUSTOMER));

        Notification::assertSentTo($admin, InstanceRequestNotification::class);
    }

    public function test_who_has_a_role_does_not_ask_for_one()
    {
        $this->expectException(InstanceMembershipException::class);
        $this->memberships()->request($this->user(Role::OPERATOR));
    }

    public function test_an_approval_follows_the_rules_of_setting_a_role()
    {
        $request = $this->memberships()->request($this->user(Role::CUSTOMER));

        try {
            $this->memberships()->approve($request, Role::ADMIN, $this->user(Role::MANAGER));
            $this->fail('A manager gave the administrator role.');
        } catch (InstanceMembershipException) {
        }

        $this->expectException(InstanceMembershipException::class);
        $this->memberships()->approve($request, Role::OPERATOR, $this->user(Role::SUPERVISOR));
    }

    public function test_a_declined_request_is_not_repeated_too_soon()
    {
        $customer = $this->user(Role::CUSTOMER);
        $this->memberships()->decline($this->memberships()->request($customer), $this->user(Role::MANAGER));

        $this->expectException(InstanceMembershipException::class);
        $this->memberships()->request($customer);
    }

    public function test_only_who_could_give_the_role_declines_a_request()
    {
        $request = $this->memberships()->request($this->user(Role::CUSTOMER));
        Gate::policy(User::class, StrictRolePolicy::class);

        try {
            $this->memberships()->decline($request, $this->user(Role::MANAGER));
            $this->fail('Someone who may not set roles declined a request.');
        } catch (InstanceMembershipException) {
        }
        $this->assertNull($request->fresh()->declined_at);

        $this->memberships()->decline($request, $this->user(Role::ADMIN));
        $this->assertNotNull($request->fresh()->declined_at);
    }

    public function test_accepting_an_invitation_settles_only_the_waiting_request_of_that_person_for_the_application()
    {
        $customer = $this->user(Role::CUSTOMER);
        $request = $this->memberships()->request($customer);
        $other = $this->memberships()->request($this->user(Role::CUSTOMER));
        $toInstance = UserInstanceRequest::create(['instance_type' => 'team', 'instance_id' => 1, 'user_id' => $customer->id]);
        [, $url] = $this->memberships()->invite('new@example.com', Role::OPERATOR, $this->user(Role::MANAGER));

        $this->memberships()->accept($this->token($url), $customer);

        $this->assertNull($request->fresh());
        $this->assertNotNull($other->fresh());
        $this->assertNotNull($toInstance->fresh());
    }

    public function test_accepting_an_invitation_keeps_a_declined_request()
    {
        $manager = $this->user(Role::MANAGER);
        $customer = $this->user(Role::CUSTOMER);
        $request = $this->memberships()->request($customer);
        $this->memberships()->decline($request, $manager);
        [, $url] = $this->memberships()->invite('new@example.com', Role::OPERATOR, $manager);

        $this->memberships()->accept($this->token($url), $customer);

        $this->assertNotNull($request->fresh());
    }

    public function test_requests_are_refused_while_they_are_off()
    {
        config(['ig-user.role_requests' => false]);

        $this->expectException(InstanceMembershipException::class);
        $this->memberships()->request($this->user(Role::CUSTOMER));
    }

    public function test_nobody_approves_the_administrator_role()
    {
        $request = $this->memberships()->request($this->user(Role::CUSTOMER));

        $this->expectException(InstanceMembershipException::class);
        $this->memberships()->approve($request, Role::ADMIN, $this->user(Role::ADMIN));
    }

    public function test_an_approval_never_lowers_a_role_given_by_hand_meanwhile_and_mails_nothing()
    {
        $customer = $this->user(Role::CUSTOMER);
        $request = $this->memberships()->request($customer);
        $customer->update(['role' => Role::MANAGER]);

        $this->memberships()->approve($request, Role::OPERATOR, $this->user(Role::MANAGER));

        $this->assertSame(Role::MANAGER, $customer->fresh()->role);
        $this->assertSame(0, UserInstanceRequest::query()->count());
        Notification::assertNotSentTo($customer, InstanceRequestApprovedNotification::class);
    }

    public function test_a_manager_is_told_they_cannot_decide_the_request_of_someone_who_became_an_administrator()
    {
        $customer = $this->user(Role::CUSTOMER);
        $request = $this->memberships()->request($customer);
        $customer->update(['role' => Role::ADMIN]);

        try {
            $this->memberships()->approve($request, Role::OPERATOR, $this->user(Role::MANAGER));
            $this->fail('A manager approved the request of an administrator.');
        } catch (InstanceMembershipException $e) {
            $this->assertSame(__('ig-user::instances.error.role-not-allowed'), $e->getMessage());
        }

        $this->assertSame(Role::ADMIN, $customer->fresh()->role);
    }

    public function test_a_link_gives_no_more_than_the_cap_of_the_day_it_is_accepted()
    {
        [, $url] = $this->memberships()->invite('new@example.com', Role::SUPERVISOR, $this->user(Role::MANAGER));
        config(['ig-user.invitation_max_role' => 'operator']);
        $customer = $this->user(Role::CUSTOMER);

        $this->memberships()->accept($this->token($url), $customer);

        $this->assertSame(Role::OPERATOR, $customer->fresh()->role);
    }

    public function test_a_stricter_policy_on_setting_roles_holds_for_invitations_too()
    {
        $manager = $this->user(Role::MANAGER);
        [, $url] = $this->memberships()->invite('new@example.com', Role::OPERATOR, $manager);
        Gate::policy(User::class, StrictRolePolicy::class);

        $this->assertSame([], $this->memberships()->invitableRoles($manager));
        $this->expectException(InstanceMembershipException::class);
        $this->memberships()->accept($this->token($url), $this->user(Role::CUSTOMER));
    }

    public function test_one_address_gets_only_so_many_invitations_to_the_application_a_day()
    {
        config(['ig-user.instance_invitation_recipient_limit' => 1]);
        $manager = $this->user(Role::MANAGER);
        $this->memberships()->invite('new@example.com', Role::OPERATOR, $manager);

        $this->expectException(InstanceMembershipException::class);
        $this->memberships()->invite('new@example.com', Role::OPERATOR, $manager);
    }

    public function test_in_a_demo_only_the_invited_address_accepts()
    {
        config(['app.demo' => true]);
        [, $url] = $this->memberships()->invite('new@example.com', Role::OPERATOR, $this->user(Role::MANAGER));

        try {
            $this->memberships()->accept($this->token($url), $this->user(Role::CUSTOMER));
            $this->fail('Another account accepted in the demo.');
        } catch (InstanceMembershipException) {
        }

        $invited = User::factory()->withRole(Role::CUSTOMER)->create(['email' => 'new@example.com']);
        $this->memberships()->accept($this->token($url), $invited);
        $this->assertSame(Role::OPERATOR, $invited->fresh()->role);
    }

    public function test_a_manager_invites_a_manager_where_allowed_until_the_inviter_steps_down()
    {
        config(['ig-user.invitation_max_role' => 'manager']);
        $manager = $this->user(Role::MANAGER);
        [, $first] = $this->memberships()->invite('one@example.com', Role::MANAGER, $manager);
        [, $second] = $this->memberships()->invite('two@example.com', Role::MANAGER, $manager);
        $customer = $this->user(Role::CUSTOMER);

        $this->memberships()->accept($this->token($first), $customer);
        $this->assertSame(Role::MANAGER, $customer->fresh()->role);

        $manager->update(['role' => Role::SUPERVISOR]);
        $this->expectException(InstanceMembershipException::class);
        $this->memberships()->accept($this->token($second), $this->user(Role::CUSTOMER));
    }

    public function test_the_link_of_a_deleted_inviter_opens_nothing()
    {
        $manager = $this->user(Role::MANAGER);
        [, $url] = $this->memberships()->invite('new@example.com', Role::OPERATOR, $manager);
        $manager->delete();

        $this->expectException(InstanceMembershipException::class);
        $this->memberships()->accept($this->token($url), $this->user(Role::CUSTOMER));
    }
}
