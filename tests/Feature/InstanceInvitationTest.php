<?php

namespace Tests\Feature;

use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Notification;
use InternetGuru\LaravelUser\Enums\Role;
use InternetGuru\LaravelUser\Http\Controllers\InstanceInvitationController;
use InternetGuru\LaravelUser\Models\UserInstanceInvitation;
use InternetGuru\LaravelUser\Support\Instances;
use Tests\InstanceTestCase;

class InstanceInvitationTest extends InstanceTestCase
{
    private Team $team;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        config(['app.demo' => false]);
        $this->team = $this->team();
        [, $url] = $this->memberships()->invite($this->team, 'new@example.com', Role::OPERATOR, $this->member($this->team, Role::MANAGER));
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $this->token = $query['token'];
    }

    public function test_the_link_moves_its_secret_out_of_the_address()
    {
        $response = $this->get(route('instances.invitation.show', ['token' => $this->token]));

        $response->assertRedirect(route('instances.invitation.show'));
        $response->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertStringNotContainsString($this->token, $response->headers->get('Location'));
    }

    public function test_the_session_holds_the_secret_encrypted_and_never_as_the_previous_page()
    {
        $this->get(route('instances.invitation.show', ['token' => $this->token]));

        $stored = session(InstanceInvitationController::SESSION_KEY);
        $this->assertStringNotContainsString($this->token, json_encode(session()->all()));
        $this->assertSame($this->token, Crypt::decryptString($stored));
        $this->assertSame(route('instances.invitation.show'), session('_previous.url'));
    }

    public function test_a_secret_of_a_wrong_length_is_not_kept()
    {
        $this->get(route('instances.invitation.show', ['token' => $this->token]));
        $this->get(route('instances.invitation.show', ['token' => str_repeat('a', 500)]))->assertRedirect(route('instances.invitation.show'));

        $this->assertNull(session(InstanceInvitationController::SESSION_KEY));
        $this->get(route('instances.invitation.show'))->assertNotFound();
    }

    public function test_a_guest_sees_what_is_offered_and_the_secret_appears_nowhere_on_the_way_to_sign_in()
    {
        $this->get(route('instances.invitation.show', ['token' => $this->token]));

        $preview = $this->get(route('instances.invitation.show'));
        $preview->assertOk()
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertSee(__('ig-user::instances.invitation.intro', ['instance' => 'Corner Bistro', 'role' => Role::OPERATOR->instanceTranslation()]))
            ->assertSee(route('login', ['register' => 'true']), false)
            ->assertDontSee($this->token)
            ->assertDontSee('new@example.com');
        $this->assertSame(route('instances.invitation.show'), session('url.intended'));

        $login = $this->get(route('login', ['register' => 'true']));
        $login->assertOk()->assertDontSee($this->token);
        $this->assertStringNotContainsString($this->token, (string) session('_previous.url'));
    }

    public function test_opening_the_link_uses_nothing_up()
    {
        $this->get(route('instances.invitation.show', ['token' => $this->token]));
        $this->get(route('instances.invitation.show'))->assertOk();

        $this->assertNull(UserInstanceInvitation::first()->accepted_at);
        $this->assertNotNull($this->memberships()->findInvitation($this->token));
    }

    public function test_accepting_needs_a_signed_in_user()
    {
        $this->get(route('instances.invitation.show', ['token' => $this->token]));

        $this->post(route('instances.invitation.accept'))->assertRedirect(route('login'));

        $this->assertNull(UserInstanceInvitation::first()->accepted_at);
    }

    public function test_a_user_who_signs_in_on_the_way_accepts_and_lands_in_the_instance()
    {
        $this->get(route('instances.invitation.show', ['token' => $this->token]));
        $this->get(route('instances.invitation.show'));
        $user = $this->customer();

        // The session survives signing in, by whichever method, and leads back to the invitation
        $this->assertSame(route('instances.invitation.show'), User::successLoginRedirect($user)->getTargetUrl());
        $this->actingAs($user);

        $this->get(route('instances.invitation.show'))
            ->assertOk()
            ->assertSee(route('instances.invitation.accept'), false)
            ->assertSee($user->email);

        $this->post(route('instances.invitation.accept'))
            ->assertRedirect($this->team->instanceUrl())
            ->assertSessionHas('success');

        $this->assertSame(Role::OPERATOR, $this->membership($this->team, $user)->role);
        $this->assertNotNull(UserInstanceInvitation::first()->accepted_at);

        // The link is used up, for this session and any other
        $this->post(route('instances.invitation.accept'))->assertRedirect(route('instances.invitation.show'));
        $this->get(route('instances.invitation.show', ['token' => $this->token]));
        $this->get(route('instances.invitation.show'))
            ->assertNotFound()
            ->assertSee(__('ig-user::instances.invitation.invalid'));
    }

    public function test_opening_invitations_does_not_use_up_the_attempts_at_a_sign_in_pin()
    {
        foreach (range(1, 6) as $ignored) {
            $this->get(route('instances.invitation.show'));
        }

        $this->post(route('pin-login.verify.submit'), ['pin' => '12345678'])->assertRedirect(route('login'));
    }

    public function test_an_unknown_link_says_so()
    {
        $this->get(route('instances.invitation.show'))
            ->assertNotFound()
            ->assertSee(__('ig-user::instances.invitation.invalid'));

        $this->get(route('instances.invitation.show', ['token' => str_repeat('x', 48)]))->assertRedirect();
        $this->get(route('instances.invitation.show'))->assertNotFound();

        $this->actingAs($this->customer())->post(route('instances.invitation.accept'))
            ->assertRedirect(route('instances.invitation.show'))
            ->assertSessionHasErrors();
    }

    public function test_a_demo_account_other_than_the_invited_one_gets_no_way_to_accept()
    {
        config(['app.demo' => true]);
        $other = User::factory()->withRole(Role::CUSTOMER)->create(['email' => 'other@example.com']);
        $this->get(route('instances.invitation.show', ['token' => $this->token]));

        $this->actingAs($other)->get(route('instances.invitation.show'))
            ->assertOk()
            ->assertSee(__('ig-user::instances.invitation.demo'))
            ->assertDontSee(route('instances.invitation.accept'), false);

        $this->post(route('instances.invitation.accept'))
            ->assertRedirect(route('instances.invitation.show'))
            ->assertSessionHasErrors();

        $this->assertNull($this->membership($this->team, $other));
        $this->assertNull(UserInstanceInvitation::first()->accepted_at);
    }

    public function test_an_address_with_markup_is_shown_as_text_in_the_messages()
    {
        $manager = $this->member($this->team, Role::MANAGER);
        $address = '"<svg/onload=alert(1)>"@evil.example';

        $this->actingAs($manager)->from(route('login'))
            ->post(Instances::route('invitations.store', $this->team), ['email' => $address, 'role' => Role::OPERATOR->value]);
        $this->assertStringContainsString('&lt;svg', session('success'));
        $this->assertStringNotContainsString('<svg', session('success'));

        $invitation = UserInstanceInvitation::query()->where('email', 'like', '%evil.example')->sole();
        $this->post(Instances::route('invitations.revoke', $this->team, ['invitation' => $invitation->id]));
        $this->assertStringContainsString('&lt;svg', session('success'));
        $this->assertStringNotContainsString('<svg', session('success'));
    }

    public function test_the_name_of_an_instance_with_markup_is_shown_as_text_in_an_error()
    {
        $this->team->update(['name' => '<svg/onload=alert(1)>']);
        $manager = $this->member($this->team, Role::MANAGER);

        $this->actingAs($manager)->withSession([InstanceInvitationController::SESSION_KEY => Crypt::encryptString($this->token)])
            ->post(route('instances.invitation.accept'));

        $this->assertStringContainsString('&lt;svg', session('errors')->first());
        $this->assertStringNotContainsString('<svg', session('errors')->first());
    }
}
