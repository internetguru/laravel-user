<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\ViewErrorBag;
use InternetGuru\LaravelUser\Enums\Role;
use InternetGuru\LaravelUser\Http\Controllers\InstanceInvitationController;
use InternetGuru\LaravelUser\Models\UserInstanceInvitation;
use InternetGuru\LaravelUser\Models\UserInstanceRequest;
use InternetGuru\LaravelUser\Notifications\InstanceInvitationNotification;
use InternetGuru\LaravelUser\Notifications\InstanceRequestNotification;
use InternetGuru\LaravelUser\Support\Instances;
use Tests\InstanceTestCase;

class InstanceMembersTest extends InstanceTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    public function test_the_members_screen_is_for_managers_of_that_instance()
    {
        $team = $this->team();
        $other = $this->team('Other');
        $manager = $this->member($team, Role::MANAGER);
        $supervisor = $this->member($team, Role::SUPERVISOR);
        $elsewhere = $this->member($other, Role::MANAGER);
        $url = Instances::route('members.index', $team);

        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs($supervisor)->get($url)->assertForbidden();
        $this->actingAs($elsewhere)->get($url)->assertForbidden();
        $this->actingAs(User::factory()->withRole(Role::MANAGER)->create())->get($url)->assertForbidden();

        $this->actingAs($manager)->get($url)
            ->assertOk()
            ->assertSee(__('ig-user::instances.members.title', ['instance' => 'Corner Bistro']))
            ->assertSeeText($supervisor->email)
            ->assertDontSee($elsewhere->email)
            ->assertSee(Instances::route('members.update', $team, ['membership' => $this->membership($team, $supervisor)->id]), false);
    }

    public function test_the_members_card_holds_who_asks_to_join_the_line_to_invite_and_the_invitations_and_nothing_for_what_is_empty()
    {
        $team = $this->team();
        $manager = $this->member($team, Role::MANAGER);
        $url = Instances::route('members.index', $team);

        $this->actingAs($manager)->get($url)
            ->assertOk()
            ->assertSee('id="instance-invitation-email"', false)
            ->assertDontSee('data-testid="instance-request-', false)
            ->assertDontSee('data-testid="instance-invitation-', false)
            ->assertDontSee('data-testid="instance-requests"', false);

        $asking = $this->customer();
        $this->memberships()->request($team, $asking);
        $invitation = $this->memberships()->invite($team, 'new@example.com', Role::OPERATOR, $manager)[0];

        // One list in one card: the members, who asks to join, the line to invite, the invitations
        $this->actingAs($manager)->get($url)
            ->assertOk()
            ->assertSeeInOrder([
                'data-testid="instance-members"',
                'data-testid="instance-member-' . $manager->id . '"',
                'data-testid="instance-request-' . $asking->id . '"',
                __('ig-user::instances.requests.mark'),
                __('ig-user::instances.requests.approve'),
                'data-testid="instance-request-decline-' . $asking->id . '"',
                'aria-label="' . e(__('ig-user::instances.requests.decline.name', ['name' => $asking->name])) . '"',
                'data-testid="instance-invitations"',
                '<div class="instance-list-lead">' . __('ig-user::instances.invitations.new') . '</div>',
                'id="instance-invitation-email"',
                __('ig-user::instances.invitations.send'),
                'data-testid="instance-invitation-' . $invitation->id . '"',
                'aria-label="' . e(__('ig-user::instances.invitations.revoke.name', ['email' => 'new@example.com'])) . '"',
                '</ul>',
            ], false);
        $this->assertSame(1, substr_count((string) $this->get($url)->getContent(), 'class="instance-list"'));
    }

    public function test_a_missing_instance_answers_as_a_foreign_one_to_all_but_administrators()
    {
        $team = $this->team();

        foreach (['/instances/team/999/members', '/instances/user/1/members', Instances::route('members.index', $team)] as $url) {
            $this->actingAs($this->customer())->get($url)->assertForbidden();
        }
        $this->actingAs($this->customer())->post('/instances/team/999/requests')->assertForbidden();

        $this->actingAs(User::factory()->withRole(Role::ADMIN)->create())->get('/instances/team/999/members')->assertNotFound();
    }

    public function test_a_row_says_the_role_once_and_names_whose_it_is_to_a_screen_reader()
    {
        $team = $this->team();
        $manager = $this->member($team, Role::MANAGER);
        $supervisor = User::factory()->withRole(Role::CUSTOMER)->create(['name' => 'Vera Novak']);
        $this->memberships()->add($team, $supervisor, Role::SUPERVISOR);

        $this->actingAs($manager)->get(Instances::route('members.index', $team))
            ->assertOk()
            ->assertSee('aria-label="' . __('ig-user::instances.members.role.name', ['name' => 'Vera Novak']) . '"', false)
            ->assertSee('<label for="instance-member-role-' . $supervisor->id . '">' . __('ig-user::instances.members.role') . '</label>', false)
            ->assertDontSee(formatInstanceRoleLabel(Role::SUPERVISOR), false)
            // With scripts the role is saved only once another one is chosen; without them the button stays enabled
            ->assertSee('data-role="supervisor"', false)
            ->assertSee('x-bind:disabled="! changed"', false)
            ->assertDontSee(' disabled', false);
    }

    public function test_blocked_emails_are_told_about_after_a_request_and_an_invitation()
    {
        config(['ig-common.email_rule_in_tests' => true, 'app.env' => 'production', 'mail.default' => 'log']);
        $team = $this->team();

        $this->actingAs($this->customer())->post(Instances::route('requests.store', $team))
            ->assertSessionHas('warning', __('ig-user::instances.request.blocked'))
            ->assertSessionMissing('success');

        $this->actingAs(User::factory()->withRole(Role::ADMIN)->create())
            ->post(Instances::route('invitations.store', $team), ['email' => 'new@example.com', 'role' => Role::OPERATOR->value])
            ->assertSessionHas('warning', __('ig-user::instances.invitations.blocked', ['email' => 'new@example.com']))
            ->assertSessionMissing('success');
    }

    public function test_a_request_to_an_instance_without_a_manager_reaches_the_administrators()
    {
        $team = $this->team();
        $this->member($team, Role::OPERATOR);
        $admin = User::factory()->withRole(Role::ADMIN)->create();
        $manager = User::factory()->withRole(Role::MANAGER)->create();
        $user = $this->customer();

        $this->actingAs($user)->post(Instances::route('requests.store', $team))
            ->assertSessionHas('success', __('ig-user::instances.request.sent.administrators', ['instance' => 'Corner Bistro']));

        Notification::assertSentTo($admin, InstanceRequestNotification::class);
        Notification::assertNotSentTo($manager, InstanceRequestNotification::class);

        $request = UserInstanceRequest::query()->forInstance($team)->firstOrFail();
        $this->actingAs($admin)
            ->post(Instances::route('requests.approve', $team, ['joinRequest' => $request->id]), ['request_role' => 'operator'])
            ->assertSessionHas('success');
        $this->assertSame(Role::OPERATOR, $this->membership($team, $user)->role);
    }

    public function test_the_account_role_is_shown_only_to_administrators()
    {
        $team = $this->team();
        $manager = $this->member($team, Role::MANAGER);
        $admin = User::factory()->withRole(Role::ADMIN)->create();
        $this->app['translator']->addLines(['user.instance-roles.manager' => 'Owner'], 'en', 'ig-user');
        // Outside a request no middleware shares the validation errors the form fields read
        view()->share('errors', new ViewErrorBag);

        $this->actingAs($manager)->get(route('users.show', $manager))
            ->assertOk()
            ->assertSee('Owner')
            ->assertDontSee(Role::CUSTOMER->translation())
            ->assertDontSee('name="role"', false);
        $this->assertStringNotContainsString(Role::CUSTOMER->translation(), Blade::render('<x-ig-user::user-menu />'));

        $this->actingAs($admin)->get(route('users.show', $manager))
            ->assertOk()
            ->assertSee(Role::CUSTOMER->translation())
            ->assertSee('name="role"', false);
        $this->assertStringContainsString(Role::ADMIN->translation(), Blade::render('<x-ig-user::user-menu />'));
    }

    public function test_a_manager_changes_a_role_and_removes_a_member()
    {
        $team = $this->team();
        $manager = $this->member($team, Role::MANAGER);
        $operator = $this->member($team, Role::OPERATOR);
        $membership = $this->membership($team, $operator);

        $this->actingAs($manager)
            ->post(Instances::route('members.update', $team, ['membership' => $membership->id]), ['member_role' => 'supervisor'])
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertSame(Role::SUPERVISOR, $this->membership($team, $operator)->role);

        $this->actingAs($manager)
            ->post(Instances::route('members.remove', $team, ['membership' => $membership->id]))
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertNull($this->membership($team, $operator));
    }

    public function test_the_members_component_shows_nothing_to_who_may_not_manage_them()
    {
        $team = $this->team();
        $manager = $this->member($team, Role::MANAGER);
        $supervisor = $this->member($team, Role::SUPERVISOR);
        $render = fn () => trim(Blade::render('<x-ig-user::instance-members :instance="$team" />', ['team' => $team]));

        $this->assertSame('', $render());

        $this->actingAs($supervisor);
        $this->assertSame('', $render());

        // Outside a request no middleware shares the validation errors the form fields read
        view()->share('errors', new ViewErrorBag);
        $this->actingAs($manager);
        $this->assertStringContainsString('data-testid="instance-members"', $render());
    }

    public function test_a_manager_who_gives_up_the_role_is_sent_to_the_instance_instead_of_a_refusal()
    {
        $team = $this->team();
        $manager = $this->member($team, Role::MANAGER);
        $this->member($team, Role::MANAGER);

        $this->actingAs($manager)->from(Instances::route('members.index', $team))
            ->post(Instances::route('members.update', $team, ['membership' => $this->membership($team, $manager)->id]), ['member_role' => 'operator'])
            ->assertRedirect($team->instanceUrl())
            ->assertSessionHas('success');

        $this->assertSame(Role::OPERATOR, $this->membership($team, $manager)->role);
    }

    public function test_who_may_not_manage_members_learns_nothing_about_which_memberships_exist()
    {
        $team = $this->team();
        $this->member($team, Role::MANAGER);
        $operator = $this->member($team, Role::OPERATOR);
        $supervisor = $this->member($team, Role::SUPERVISOR);

        foreach ([$this->membership($team, $supervisor)->id, 999] as $id) {
            $this->actingAs($operator)->post(Instances::route('members.remove', $team, ['membership' => $id]))->assertForbidden();
            $this->actingAs($operator)->post(Instances::route('members.update', $team, ['membership' => $id]), ['member_role' => 'operator'])->assertForbidden();
        }
    }

    public function test_a_member_finds_their_instances_on_their_own_detail_and_leaves_from_there()
    {
        $team = $this->team();
        $this->member($team, Role::MANAGER);
        $operator = $this->member($team, Role::OPERATOR);
        $leave = Instances::route('members.remove', $team, ['membership' => $this->membership($team, $operator)->id]);

        $this->actingAs($operator)->get(route('users.show', $operator))
            ->assertOk()
            ->assertSee('data-testid="instance-roles"', false)
            ->assertSee('Corner Bistro')
            ->assertSee($leave, false);

        // Somebody else's detail says nothing of the instances they are in
        $this->actingAs(User::factory()->withRole(Role::ADMIN)->create())->get(route('users.show', $operator))
            ->assertOk()
            ->assertDontSee('data-testid="instance-roles"', false);

        $this->actingAs($operator)->post($leave)->assertRedirect(route('users.show', $operator));
        $this->assertNull($this->membership($team, $operator));
    }

    public function test_a_demo_says_when_no_mail_went_out()
    {
        config(['app.demo' => true]);
        $team = $this->team();
        $manager = $this->member($team, Role::MANAGER);

        $this->actingAs($manager)
            ->post(Instances::route('invitations.store', $team), ['email' => 'stranger@example.com', 'role' => 'operator'])
            ->assertSessionHas('success', __('ig-user::instances.invitations.made', ['email' => 'stranger@example.com']));

        Notification::assertNothingSent();
    }

    public function test_a_membership_of_another_instance_is_out_of_reach()
    {
        $team = $this->team();
        $other = $this->team('Other');
        $manager = $this->member($team, Role::MANAGER);
        $outsider = $this->member($other, Role::OPERATOR);

        $this->actingAs($manager)
            ->post(Instances::route('members.remove', $team, ['membership' => $this->membership($other, $outsider)->id]))
            ->assertNotFound();

        $this->assertNotNull($this->membership($other, $outsider));
    }

    public function test_the_last_manager_is_told_why_they_stay()
    {
        $team = $this->team();
        $manager = $this->member($team, Role::MANAGER);

        $this->actingAs($manager)
            ->post(Instances::route('members.remove', $team, ['membership' => $this->membership($team, $manager)->id]))
            ->assertRedirect()
            ->assertSessionHasErrors();

        $this->assertNotNull($this->membership($team, $manager));
    }

    public function test_a_member_leaves_without_being_a_manager()
    {
        $team = $this->team();
        $this->member($team, Role::MANAGER);
        $operator = $this->member($team, Role::OPERATOR);
        $supervisor = $this->member($team, Role::SUPERVISOR);

        $this->actingAs($operator)
            ->post(Instances::route('members.remove', $team, ['membership' => $this->membership($team, $supervisor)->id]))
            ->assertForbidden();

        $this->actingAs($operator)
            ->post(Instances::route('members.remove', $team, ['membership' => $this->membership($team, $operator)->id]))
            ->assertRedirect(route('users.show', $operator));

        $this->assertNull($this->membership($team, $operator));
        $this->assertNotNull($this->membership($team, $supervisor));
    }

    public function test_an_invitation_is_sent_and_its_link_shown_once()
    {
        $team = $this->team();
        $manager = $this->member($team, Role::MANAGER);
        $members = Instances::route('members.index', $team);

        $response = $this->actingAs($manager)->from($members)
            ->post(Instances::route('invitations.store', $team), ['email' => 'new@example.com', 'role' => 'operator'])
            ->assertRedirect($members);

        $flashed = session(InstanceInvitationController::LINK_FLASH_KEY)['url'];
        $link = Crypt::decryptString($flashed);
        $this->assertStringNotContainsString('token=', $flashed);
        Notification::assertSentOnDemand(InstanceInvitationNotification::class);

        $this->get($members)->assertOk()->assertSee($link)->assertSeeText('new@example.com');
        $this->get($members)->assertOk()->assertDontSee($link)->assertSeeText('new@example.com');
    }

    public function test_an_invitation_link_is_shown_only_on_the_members_screen_of_its_instance()
    {
        $team = $this->team();
        $other = $this->team('Other');
        $manager = $this->member($team, Role::MANAGER);
        $this->memberships()->add($other, $manager, Role::MANAGER);

        $this->actingAs($manager)
            ->post(Instances::route('invitations.store', $team), ['email' => 'new@example.com', 'role' => 'operator']);
        $link = Crypt::decryptString(session(InstanceInvitationController::LINK_FLASH_KEY)['url']);

        $this->get(Instances::route('members.index', $other))->assertOk()->assertDontSee($link)
            ->assertDontSee('data-testid="instance-invitation-link"', false);
    }

    public function test_an_invitation_above_the_allowed_role_is_refused()
    {
        $team = $this->team();
        $manager = $this->member($team, Role::MANAGER);

        $this->actingAs($manager)
            ->post(Instances::route('invitations.store', $team), ['email' => 'boss@example.com', 'role' => 'manager'])
            ->assertSessionHasErrors();
        $this->actingAs($this->member($team, Role::SUPERVISOR))
            ->post(Instances::route('invitations.store', $team), ['email' => 'new@example.com', 'role' => 'operator'])
            ->assertForbidden();

        $this->assertSame(0, UserInstanceInvitation::count());
    }

    public function test_a_manager_revokes_an_invitation()
    {
        $team = $this->team();
        $manager = $this->member($team, Role::MANAGER);
        [$invitation] = $this->memberships()->invite($team, 'new@example.com', Role::OPERATOR, $manager);

        $this->actingAs($manager)
            ->post(Instances::route('invitations.revoke', $team, ['invitation' => $invitation->id]))
            ->assertRedirect();

        $this->assertNotNull($invitation->refresh()->revoked_at);
    }

    public function test_a_signed_in_user_asks_to_join_and_a_manager_decides()
    {
        $team = $this->team();
        $manager = $this->member($team, Role::MANAGER);
        $first = $this->customer();
        $second = $this->customer();

        $this->post(Instances::route('requests.store', $team))->assertRedirect(route('login'));
        foreach ([$first, $second] as $user) {
            $this->actingAs($user)->post(Instances::route('requests.store', $team))->assertRedirect()->assertSessionHas('success');
        }
        $this->actingAs($first)
            ->post(Instances::route('requests.approve', $team, ['joinRequest' => UserInstanceRequest::first()->id]), ['request_role' => 'operator'])
            ->assertForbidden();

        $this->actingAs($manager)->get(Instances::route('members.index', $team))
            ->assertOk()->assertSeeText($first->email)->assertSeeText($second->email);

        $requests = UserInstanceRequest::query()->forInstance($team)->get()->keyBy('user_id');
        $this->actingAs($manager)
            ->post(Instances::route('requests.approve', $team, ['joinRequest' => $requests[$first->id]->id]), ['request_role' => 'operator'])
            ->assertRedirect()->assertSessionHas('success');
        $this->actingAs($manager)
            ->post(Instances::route('requests.decline', $team, ['joinRequest' => $requests[$second->id]->id]))
            ->assertRedirect()->assertSessionHas('success');

        $this->assertSame(Role::OPERATOR, $this->membership($team, $first)->role);
        $this->assertNull($this->membership($team, $second));
        $this->assertSame(0, UserInstanceRequest::query()->pending()->count());
    }

    public function test_asking_to_join_is_throttled_on_its_own()
    {
        config(['ig-user.instance_request_max_waiting' => 0]);
        $user = $this->customer();
        $manager = $this->member($this->team(), Role::MANAGER);

        foreach (range(1, 5) as $number) {
            $this->actingAs($user)->post(Instances::route('requests.store', $this->team("Team $number")))->assertRedirect();
        }
        $this->actingAs($user)->post(Instances::route('requests.store', $this->team('One too many')))->assertTooManyRequests();

        // The counter is the requester's and of this route alone
        $this->actingAs($user)->get(route('instances.invitation.show'))->assertNotFound();
        $this->actingAs($manager)->post(Instances::route('requests.store', $this->team('Another')))->assertRedirect();
        $this->assertSame(5, UserInstanceRequest::query()->where('user_id', $user->id)->count());
    }

    public function test_the_join_form_follows_where_the_user_stands()
    {
        $team = $this->team();
        $this->member($team, Role::MANAGER);
        $render = fn () => Blade::render('<x-ig-user::instance-request :instance="$team" />', ['team' => $team]);

        $this->assertStringContainsString(__('ig-user::instances.request.sign-in'), $render());

        $user = $this->customer();
        $this->actingAs($user);
        $this->assertStringContainsString(Instances::route('requests.store', $team), $render());

        $this->memberships()->request($team, $user);
        $this->assertStringContainsString(__('ig-user::instances.request.pending', ['instance' => 'Corner Bistro']), $render());

        $this->memberships()->add($team, $user, Role::OPERATOR);
        $this->assertStringContainsString(__('ig-user::instances.request.member', ['instance' => 'Corner Bistro']), $render());
    }

    public function test_the_join_form_posts_to_the_application_when_it_finds_the_instance_itself()
    {
        $this->actingAs($this->customer());

        $html = Blade::render('<x-ig-user::instance-request action="/join"><input name="address" /></x-ig-user::instance-request>');

        $this->assertStringContainsString('action="/join"', $html);
        $this->assertStringContainsString('name="address"', $html);
        $this->assertStringContainsString(__('ig-user::instances.request.submit'), $html);
    }
}
