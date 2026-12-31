<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Support\Facades\Notification;
use InternetGuru\LaravelRecaptchaV3\RecaptchaV3;
use InternetGuru\LaravelUser\Enums\Provider;
use InternetGuru\LaravelUser\Enums\Role;
use InternetGuru\LaravelUser\Models\PinLogin;
use InternetGuru\LaravelUser\Models\UserInstanceInvitation;
use InternetGuru\LaravelUser\Notifications\PinLoginNotification;
use Laravel\Socialite\Two\User as SocialiteUser;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\ApplicationTestCase;

class SafeModeTest extends ApplicationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        config(['ig-common.safe.enabled' => true]);
    }

    public function test_the_sign_in_form_says_why_no_account_can_be_created()
    {
        $this->get(route('login', ['register' => 'true']))
            ->assertOk()
            ->assertSee('data-bs-title="' . __('ig-user::messages.register.safe-mode') . '"', false)
            ->assertSee('register: false', false);

        config(['ig-common.safe.enabled' => false]);
        $this->get(route('login', ['register' => 'true']))
            ->assertDontSee(__('ig-user::messages.register.safe-mode'))
            ->assertSee('register: true', false);
    }

    public function test_a_new_email_gets_no_pin_even_when_invited()
    {
        config(['ig-common.safe.enabled' => false]);
        $this->memberships()->invite('new@example.com', Role::OPERATOR, $this->user(Role::MANAGER));
        config(['ig-common.safe.enabled' => true]);

        $this->post(route('pin-login.form'), ['email' => 'new@example.com', 'register' => 'true'])
            ->assertSessionHasErrors(['email' => __('ig-user::messages.register.safe-mode')]);

        $this->assertDatabaseCount('pin_logins', 0);
        Notification::assertSentTimes(PinLoginNotification::class, 0);
    }

    public function test_a_pin_sent_before_opens_no_account_and_an_automatic_one_stays_closed()
    {
        $automatic = User::factory()->automatic()->create();
        $this->submitPin('new@example.com')->assertSessionHasErrors();
        $this->submitPin($automatic->email, $automatic)->assertSessionHasErrors();

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'new@example.com']);
        $this->assertTrue($automatic->refresh()->isAutomatic());
    }

    public function test_an_existing_user_signs_in_by_pin_and_is_remembered()
    {
        $user = $this->user(Role::CUSTOMER);

        $response = $this->submitPin($user->email, $user);

        $this->assertAuthenticatedAs($user);
        $response->assertCookie(auth()->guard()->getRecallerName());
    }

    public function test_providers_open_no_account_but_let_an_existing_user_in_without_linking()
    {
        $user = $this->user(Role::CUSTOMER);

        User::socialiteRegister(Provider::GOOGLE, $this->providerUser('new@example.com'));
        $this->assertGuest();
        $this->assertSame(__('ig-user::messages.register.safe-mode'), session('errors')->first());

        User::socialiteLoginAndConnect(Provider::GOOGLE, $this->providerUser($user->email));
        $this->assertAuthenticatedAs($user);
        $this->assertSame(0, $user->socialites()->count());
    }

    public function test_sign_in_asks_for_recaptcha_at_both_steps_with_a_score_people_reach()
    {
        $user = $this->user(Role::CUSTOMER);
        $recaptcha = $this->mock(RecaptchaV3::class);
        $recaptcha->shouldReceive('isEnabled')->andReturn(true);
        $recaptcha->shouldReceive('verify')->with('token', null, 'pin_login_form', 0.7)->once()->andReturn(true);
        $recaptcha->shouldReceive('verify')->with('token', null, 'pin_login_verify_submit', 0.7)->once()->andReturn(true);

        $this->post(route('pin-login.form'), ['email' => $user->email, 'g-recaptcha-response' => 'token'])->assertSessionHasNoErrors();
        $pin = PinLogin::firstOrFail()->pin;
        $this->post(route('pin-login.verify.submit'), ['pin' => $pin])->assertSessionHasErrors('g-recaptcha-response');
        $this->post(route('pin-login.verify.submit'), ['pin' => $pin, 'g-recaptcha-response' => 'token']);

        $this->assertAuthenticatedAs($user);
    }

    /** @param  array<string, string>  $input */
    #[DataProvider('pausedActions')]
    public function test_a_manager_changes_no_account(string $route, array $input)
    {
        $manager = $this->user(Role::MANAGER);
        $user = $this->user(Role::CUSTOMER);
        $before = $user->refresh()->only('name', 'email', 'phone', 'role');
        $input = array_map(fn (string $value) => $value === 'MANAGER_ID' ? (string) $manager->id : $value, $input);

        $this->actingAs($manager)->from('/')->post(route($route, $user), $input)
            ->assertRedirect('/');
        $this->assertSame(__('ig-user::messages.safe-mode.paused'), session('errors')?->first());
        $this->actingAs($manager)->postJson(route($route, $user), $input)->assertForbidden();

        $this->assertEquals($before, $user->refresh()->only('name', 'email', 'phone', 'role'));
        $this->assertDatabaseCount('user_instance_invitations', 0);
        $this->assertDatabaseCount('user_instance_requests', 0);
    }

    /** @return array<string, array{string, array<string, string>}> */
    public static function pausedActions(): array
    {
        return [
            'name' => ['users.update', ['name' => 'Jane Doe']],
            'email' => ['users.update', ['email' => 'jane@example.com']],
            'phone' => ['users.update', ['phone' => '+420777777777']],
            'role' => ['users.update', ['role' => Role::OPERATOR->value]],
            'merge' => ['users.merge', ['merge_user_id' => 'MANAGER_ID']],
            'split' => ['users.unmerge', ['merge_user_id' => 'MANAGER_ID']],
            'invitation' => ['users.invitations.store', ['email' => 'new@example.com', 'role' => Role::OPERATOR->value]],
            'role request' => ['users.requests.store', ['request_role' => Role::OPERATOR->value]],
        ];
    }

    public function test_the_pin_is_mailed_when_only_essential_notifications_are()
    {
        config(['ig-common.safe.essential_notifications' => []]);
        $pin = new PinLogin(['pin' => '11111111', 'email' => 'jane@example.com', 'expires_at' => now()->addMinutes(10)]);

        $event = new NotificationSending(new AnonymousNotifiable, new PinLoginNotification($pin), 'mail');
        $this->assertNotFalse(event($event, halt: true));
    }

    public function test_an_invitation_waits_unchanged_and_can_still_be_revoked()
    {
        config(['ig-common.safe.enabled' => false]);
        $manager = $this->user(Role::MANAGER);
        [, $url] = $this->memberships()->invite('new@example.com', Role::OPERATOR, $manager);
        $expires = UserInstanceInvitation::firstOrFail()->expires_at;
        config(['ig-common.safe.enabled' => true]);
        $customer = $this->user(Role::CUSTOMER);

        $this->actingAs($customer)->get($url);
        $this->actingAs($customer)->post(route('instances.invitation.accept'))->assertSessionHasErrors();
        $this->assertSame(Role::CUSTOMER, $customer->refresh()->role);
        $this->assertEquals($expires, UserInstanceInvitation::firstOrFail()->expires_at);

        $this->actingAs($manager)->post(route('users.invitations.revoke', UserInstanceInvitation::firstOrFail()))->assertSessionHasNoErrors();
    }

    public function test_a_signed_in_user_neither_links_nor_unlinks_a_provider()
    {
        $user = $this->user(Role::CUSTOMER);
        $user->socialites()->create(['provider' => Provider::GOOGLE, 'provider_id' => '1', 'name' => 'Jane', 'email' => $user->email]);

        foreach (['connect', 'disconnect'] as $action) {
            $this->actingAs($user)->get(route('socialite.action', ['provider' => 'google', 'action' => $action]));
            $this->assertSame(__('ig-user::messages.safe-mode.paused'), session('errors')?->first());
        }
        $this->assertSame(1, $user->socialites()->count());
    }

    public function test_paused_controls_stay_in_place_with_their_reason()
    {
        $manager = $this->user(Role::MANAGER);
        $manager->socialites()->create(['provider' => Provider::GOOGLE, 'provider_id' => '1', 'name' => 'Jane', 'email' => $manager->email]);
        $hint = 'data-bs-title="' . __('ig-user::messages.safe-mode.paused') . '"';

        $detail = $this->actingAs($manager)->get(route('users.show', $manager))->assertOk()
            ->assertSee(__('ig-user::socialite.unlink'))
            ->assertDontSee('/google/disconnect', false)
            ->assertDontSee('/google/connect', false)
            ->assertDontSee('editName = open', false);
        $this->assertGreaterThan(4, substr_count($detail->getContent(), $hint));

        $this->actingAs($manager)->get(route('users.index'))->assertOk()
            ->assertSee(__('ig-user::instances.invitations.send'))
            ->assertSee($hint, false);

        config(['ig-common.safe.enabled' => false]);
        $this->actingAs($manager)->get(route('users.show', $manager))->assertDontSee($hint, false)->assertSee('editName = open', false);
    }

    public function test_the_notice_shows_next_to_the_system_message_and_nobody_is_asked_to_link()
    {
        config(['app.readonly' => true]);
        $this->blade('<x-ig-user::system-notice sysMessage="Plan notice" />')
            ->assertSee('data-testid="safe-mode-info"', false)
            ->assertSee('data-testid="readonly-mode-info"', false)
            ->assertSee('Plan notice');

        $this->actingAs($this->user(Role::CUSTOMER));
        $this->blade('<x-ig-user::system-notice />')->assertDontSee('data-testid="identity-link"', false);
    }

    private function submitPin(string $email, ?User $user = null)
    {
        PinLogin::create([
            'user_id' => $user?->id,
            'email' => $email,
            'pin' => '11111111',
            'expires_at' => now()->addMinutes(10),
            'register' => true,
        ]);

        return $this->withSession([PinLogin::SESSION_KEY => $email])->post(route('pin-login.verify.submit'), ['pin' => '11111111']);
    }

    private function providerUser(string $email): SocialiteUser
    {
        return (new SocialiteUser)->map(['id' => 'provider-id', 'name' => 'Jane Doe', 'email' => $email]);
    }
}
