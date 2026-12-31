<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use InternetGuru\LaravelUser\Enums\Role;
use InternetGuru\LaravelUser\Http\Controllers\InstanceInvitationController;
use InternetGuru\LaravelUser\Models\UserInstanceInvitation;
use InternetGuru\LaravelUser\Models\UserInstanceRequest;
use Tests\ApplicationTestCase;
use Tests\Concerns\StrictRolePolicy;

class ApplicationInvitationTest extends ApplicationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    public function test_a_manager_invites_from_the_user_list_and_sees_the_link_once()
    {
        $manager = $this->user(Role::MANAGER);

        $this->actingAs($manager)->get(route('users.index'))
            ->assertOk()
            ->assertSee('data-testid="application-invitations"', false);

        $this->actingAs($manager)
            ->from(route('users.index'))
            ->post(route('users.invitations.store'), ['email' => 'new@example.com', 'role' => Role::SUPERVISOR->value])
            ->assertRedirect(route('users.index'))
            ->assertSessionHas(InstanceInvitationController::LINK_FLASH_KEY);

        // The fresh link lives for one page load, so the folded panel opens itself to show it
        $this->actingAs($manager)->get(route('users.index'))
            ->assertSee('data-testid="application-invitation-link"', false)
            ->assertSee('data-testid="user-management" open', false);
        $this->actingAs($manager)->get(route('users.index'))
            ->assertDontSee('data-testid="application-invitation-link"', false);
    }

    public function test_an_invalid_invitation_opens_the_folded_panel_to_show_the_error()
    {
        $manager = $this->user(Role::MANAGER);

        $this->actingAs($manager)
            ->from(route('users.index'))
            ->post(route('users.invitations.store'), ['email' => 'not-an-email', 'role' => Role::SUPERVISOR->value])
            ->assertRedirect(route('users.index'))
            ->assertSessionHasErrors('email');

        $this->actingAs($manager)->get(route('users.index'))
            ->assertSee('data-testid="user-management" open', false);
    }

    public function test_who_may_not_list_the_users_neither_sees_nor_sends_invitations()
    {
        $supervisor = $this->user(Role::SUPERVISOR);

        $this->actingAs($supervisor)
            ->post(route('users.invitations.store'), ['email' => 'new@example.com', 'role' => Role::OPERATOR->value])
            ->assertForbidden();
        $this->assertSame(0, UserInstanceInvitation::query()->count());
    }

    public function test_an_invited_person_gets_the_role_through_the_link_that_hides_its_secret()
    {
        [, $url] = $this->memberships()->invite('new@example.com', Role::OPERATOR, $this->user(Role::MANAGER));
        $customer = $this->user(Role::CUSTOMER);

        $this->actingAs($customer)->get($url)->assertRedirect(route('instances.invitation.show'));
        $this->actingAs($customer)->get(route('instances.invitation.show'))
            ->assertOk()
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertSee('Corner Bistro');

        $this->actingAs($customer)->post(route('instances.invitation.accept'))->assertRedirect(url('/'));

        $this->assertSame(Role::OPERATOR, $customer->fresh()->role);
        $this->assertNull(session(InstanceInvitationController::SESSION_KEY));
    }

    public function test_a_revoked_invitation_no_longer_opens()
    {
        $manager = $this->user(Role::MANAGER);
        [$invitation, $url] = $this->memberships()->invite('new@example.com', Role::OPERATOR, $manager);

        $this->actingAs($manager)->post(route('users.invitations.revoke', ['invitation' => $invitation->id]))->assertRedirect();

        $this->actingAs($this->user(Role::CUSTOMER))->get($url);
        $this->get(route('instances.invitation.show'))->assertNotFound();
    }

    public function test_a_waiting_invitation_is_revoked_even_after_invitations_are_turned_off()
    {
        $manager = $this->user(Role::MANAGER);
        [$invitation] = $this->memberships()->invite('new@example.com', Role::OPERATOR, $manager);
        config(['ig-user.invitation_max_role' => Role::CUSTOMER->value]);

        $this->actingAs($manager)->get(route('users.index'))
            ->assertDontSee('data-testid="application-invitations"', false)
            ->assertSee('data-testid="application-invitation-' . $invitation->id . '"', false);
        $this->actingAs($manager)
            ->from(route('users.index'))
            ->post(route('users.invitations.revoke', ['invitation' => $invitation->id]))
            ->assertRedirect(route('users.index'))
            ->assertSessionHas('success');

        $this->assertNotNull($invitation->fresh()->revoked_at);
    }

    public function test_a_user_asks_for_a_role_and_a_manager_approves_it_above_the_list()
    {
        $customer = $this->user(Role::CUSTOMER);
        $manager = $this->user(Role::MANAGER);

        $this->actingAs($customer)->post(route('users.requests.store'))->assertSessionHasNoErrors();
        $request = UserInstanceRequest::query()->forApplication()->sole();

        $this->actingAs($manager)->get(route('users.index'))->assertSee('data-testid="application-request-' . $customer->id . '"', false);
        $this->actingAs($customer)
            ->post(route('users.requests.approve', ['roleRequest' => $request->id]), ['request_role' => Role::OPERATOR->value])
            ->assertForbidden();

        $this->actingAs($manager)
            ->post(route('users.requests.approve', ['roleRequest' => $request->id]), ['request_role' => Role::OPERATOR->value])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', __('ig-user::instances.requests.app.approved', ['name' => e($customer->name)]));

        $this->assertSame(Role::OPERATOR, $customer->fresh()->role);
    }

    public function test_an_approval_that_changes_nothing_does_not_say_the_role_was_given()
    {
        $customer = $this->user(Role::CUSTOMER);
        $request = $this->memberships()->request($customer);
        $customer->update(['role' => Role::SUPERVISOR]);

        $this->actingAs($this->user(Role::MANAGER))
            ->post(route('users.requests.approve', ['roleRequest' => $request->id]), ['request_role' => Role::OPERATOR->value])
            ->assertSessionHas('success', __('ig-user::instances.requests.app.unchanged', ['name' => e($customer->name)]));
    }

    public function test_the_buttons_to_decline_and_revoke_say_whose_row_it_is()
    {
        $manager = $this->user(Role::MANAGER);
        $customer = $this->user(Role::CUSTOMER);
        $this->memberships()->invite('new@example.com', Role::OPERATOR, $manager);
        $this->memberships()->request($customer);

        $this->actingAs($manager)->get(route('users.index'))
            ->assertSee('aria-label="' . e(__('ig-user::instances.requests.decline.name', ['name' => $customer->name])) . '"', false)
            ->assertSee('aria-label="' . e(__('ig-user::instances.invitations.revoke.name', ['email' => 'new@example.com'])) . '"', false);
    }

    public function test_who_may_not_set_roles_sees_a_request_but_neither_decides_nor_declines_it()
    {
        $customer = $this->user(Role::CUSTOMER);
        $request = $this->memberships()->request($customer);
        Gate::policy(User::class, StrictRolePolicy::class);
        $manager = $this->user(Role::MANAGER);

        $this->actingAs($manager)->get(route('users.index'))
            ->assertSee('data-testid="application-request-' . $customer->id . '"', false)
            ->assertSee(__('ig-user::instances.requests.app.out-of-reach'))
            ->assertDontSee('data-testid="application-request-decline-' . $customer->id . '"', false);
        $this->actingAs($manager)
            ->from(route('users.index'))
            ->post(route('users.requests.decline', ['roleRequest' => $request->id]))
            ->assertRedirect(route('users.index'))
            ->assertSessionHasErrors();
        $this->assertNull($request->fresh()->declined_at);

        $this->actingAs($this->user(Role::ADMIN))->get(route('users.index'))
            ->assertSee('data-testid="application-request-decline-' . $customer->id . '"', false);
    }

    public function test_who_may_not_list_the_users_neither_revokes_nor_decides()
    {
        [$invitation] = $this->memberships()->invite('new@example.com', Role::OPERATOR, $this->user(Role::MANAGER));
        $request = $this->memberships()->request($this->user(Role::CUSTOMER));
        $this->actingAs($this->user(Role::SUPERVISOR));

        $this->get(route('users.index'))->assertForbidden();
        $this->post(route('users.invitations.revoke', ['invitation' => $invitation->id]))->assertForbidden();
        $this->post(route('users.requests.decline', ['roleRequest' => $request->id]))->assertForbidden();
        $this->assertNull($invitation->fresh()->revoked_at);
    }

    public function test_an_invitation_into_an_instance_is_out_of_reach_of_the_application_routes()
    {
        $instanceInvitation = UserInstanceInvitation::create([
            'instance_type' => 'team', 'instance_id' => 1, 'email' => 'new@example.com', 'role' => Role::OPERATOR,
            'token_hash' => hash('sha256', 'x'), 'invited_by' => $this->user(Role::MANAGER)->id, 'expires_at' => now()->addDay(),
        ]);

        $this->actingAs($this->user(Role::MANAGER))
            ->post(route('users.invitations.revoke', ['invitation' => $instanceInvitation->id]))
            ->assertNotFound();
        $this->assertNull($instanceInvitation->fresh()->revoked_at);
    }
}
