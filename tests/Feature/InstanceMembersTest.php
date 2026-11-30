<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Notification;
use InternetGuru\LaravelUser\Enums\Role;
use InternetGuru\LaravelUser\Http\Controllers\InstanceInvitationController;
use InternetGuru\LaravelUser\Models\UserInstanceInvitation;
use InternetGuru\LaravelUser\Models\UserInstanceRequest;
use InternetGuru\LaravelUser\Notifications\InstanceInvitationNotification;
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
            ->assertSee($supervisor->email)
            ->assertDontSee($elsewhere->email)
            ->assertSee(Instances::route('members.update', $team, ['membership' => $this->membership($team, $supervisor)->id]), false);
    }

    public function test_an_unknown_instance_is_not_found()
    {
        $this->actingAs($this->customer())->get('/instances/team/999/members')->assertNotFound();
        $this->actingAs($this->customer())->get('/instances/user/1/members')->assertNotFound();
    }

    public function test_a_manager_changes_a_role_and_removes_a_member()
    {
        $team = $this->team();
        $manager = $this->member($team, Role::MANAGER);
        $operator = $this->member($team, Role::OPERATOR);
        $membership = $this->membership($team, $operator);

        $this->actingAs($manager)
            ->post(Instances::route('members.update', $team, ['membership' => $membership->id]), ['role' => 'supervisor'])
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertSame(Role::SUPERVISOR, $this->membership($team, $operator)->role);

        $this->actingAs($manager)
            ->post(Instances::route('members.remove', $team, ['membership' => $membership->id]))
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertNull($this->membership($team, $operator));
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
            ->assertRedirect('/');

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

        $link = session(InstanceInvitationController::LINK_FLASH_KEY)['url'];
        Notification::assertSentOnDemand(InstanceInvitationNotification::class);

        $this->get($members)->assertOk()->assertSee($link)->assertSee('new@example.com');
        $this->get($members)->assertOk()->assertDontSee($link)->assertSee('new@example.com');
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
            ->post(Instances::route('requests.approve', $team, ['joinRequest' => UserInstanceRequest::first()->id]), ['role' => 'operator'])
            ->assertForbidden();

        $this->actingAs($manager)->get(Instances::route('members.index', $team))
            ->assertOk()->assertSee($first->email)->assertSee($second->email);

        $requests = UserInstanceRequest::query()->forInstance($team)->get()->keyBy('user_id');
        $this->actingAs($manager)
            ->post(Instances::route('requests.approve', $team, ['joinRequest' => $requests[$first->id]->id]), ['role' => 'operator'])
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
