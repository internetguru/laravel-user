<?php

namespace Tests\Feature\Http\Controllers;

use App\Models\User;
use Closure;
use Illuminate\Auth\Events\Registered;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use InternetGuru\LaravelCommon\Support\Throttle;
use InternetGuru\LaravelRecaptchaV3\RecaptchaV3;
use InternetGuru\LaravelUser\Enums\Provider;
use InternetGuru\LaravelUser\LaravelUserServiceProvider;
use InternetGuru\LaravelUser\Models\PinLogin;
use InternetGuru\LaravelUser\Notifications\PinLoginNotification;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\TestCase;

class PinLoginControllerTest extends TestCase
{
    public function test_send_pin_creates_pin_login_record()
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'test@example.com']);

        $response = $this->post(route('pin-login.form'), [
            'email' => 'test@example.com',
        ]);

        $response->assertRedirect(route('pin-login.verify'));
        $response->assertSessionHas(PinLogin::SESSION_KEY, 'test@example.com');
        $this->assertDatabaseHas('pin_logins', [
            'user_id' => $user->id,
            'register' => false,
        ]);
        Notification::assertCount(1);
    }

    public function test_send_pin_with_register()
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'test@example.com']);

        $response = $this->post(route('pin-login.form'), [
            'email' => 'test@example.com',
            'register' => 'true',
        ]);

        $response->assertRedirect(route('pin-login.verify'));
        $response->assertSessionHas(PinLogin::SESSION_KEY, 'test@example.com');
        $this->assertDatabaseHas('pin_logins', [
            'user_id' => $user->id,
            'register' => true,
        ]);
    }

    public function test_send_pin_updates_existing_record()
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'test@example.com']);

        $this->travel(-2)->minutes();
        PinLogin::create([
            'user_id' => $user->id,
            'email' => $user->email,
            'pin' => '11111111',
            'expires_at' => now()->subMinutes(5),
            'register' => false,
        ]);
        $this->travelBack();

        $response = $this->post(route('pin-login.form'), [
            'email' => 'test@example.com',
            'register' => 'true',
        ]);

        $response->assertRedirect(route('pin-login.verify'));
        $response->assertSessionHas(PinLogin::SESSION_KEY, 'test@example.com');
        $this->assertDatabaseCount('pin_logins', 1);
        $this->assertDatabaseHas('pin_logins', [
            'user_id' => $user->id,
            'register' => true,
        ]);
        $this->assertDatabaseMissing('pin_logins', [
            'pin' => '11111111',
        ]);
    }

    public function test_resend_preserves_register()
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'test@example.com']);

        $this->travel(-2)->minutes();
        PinLogin::create([
            'user_id' => $user->id,
            'email' => $user->email,
            'pin' => '11111111',
            'expires_at' => now()->subMinutes(5),
            'register' => true,
        ]);
        $this->travelBack();

        $response = $this->withSession([PinLogin::SESSION_KEY => 'test@example.com'])->post(route('pin-login.form'), [
            'resend' => '1',
            'register' => 'false',
        ]);

        $response->assertRedirect(route('pin-login.verify'));
        $response->assertSessionHas(PinLogin::SESSION_KEY, 'test@example.com');
        $this->assertDatabaseHas('pin_logins', [
            'user_id' => $user->id,
            'register' => true,
        ]);
    }

    public function test_send_pin_email_not_found()
    {
        $response = $this->post(route('pin-login.form'), [
            'email' => 'nonexistent@example.com',
        ]);

        $response->assertRedirect();
        $response->assertSessionHasErrors(['email' => __('ig-user::messages.login.notfound')]);
    }

    public function test_send_pin_without_recaptcha_token_is_refused_when_recaptcha_is_enabled()
    {
        Notification::fake();
        User::factory()->create(['email' => 'test@example.com']);
        $this->mock(RecaptchaV3::class, function ($mock) {
            $mock->shouldReceive('isEnabled')->andReturn(true);
            $mock->shouldReceive('verify')->andReturn(true);
        });

        $response = $this->post(route('pin-login.form'), [
            'email' => 'test@example.com',
        ]);

        $response->assertSessionHasErrors(['g-recaptcha-response' => __('recaptchav3::messages.not-loaded')]);
        $this->assertDatabaseCount('pin_logins', 0);
        Notification::assertNothingSent();
    }

    public function test_the_form_fetches_its_token_for_the_action_the_controller_checks()
    {
        Notification::fake();
        User::factory()->create(['email' => 'test@example.com']);
        $recaptcha = $this->mock(RecaptchaV3::class);
        $recaptcha->shouldReceive('isEnabled')->andReturn(true);
        $recaptcha->shouldReceive('initJs')->andReturn('');
        $recaptcha->shouldReceive('livewire')->andReturn('');
        $recaptcha->shouldReceive('field')->andReturn('');
        $recaptcha->shouldReceive('script')->andReturnUsing(fn (string $action) => "[action:$action]");
        $recaptcha->shouldReceive('verify')->once()->with('token', null, 'pin_login_form')->andReturn(true);

        $this->get(route('login'))->assertSee('[action:pin_login_form]', false);
        $this->post(route('pin-login.form'), ['email' => 'test@example.com', 'g-recaptcha-response' => 'token'])
            ->assertRedirect(route('pin-login.verify'));
    }

    public function test_pin_emails_are_limited_per_visitor_across_addresses()
    {
        Notification::fake();
        $this->freezeTime();
        config(['ig-common.throttle.mode' => 'log', 'ig-common.throttle.budgets.pin-login-email.limit' => 2]);
        $send = fn (string $email) => $this->from(route('login'))->post(route('pin-login.form'), ['email' => $email, 'register' => '1']);

        $send('a@example.com')->assertRedirect(route('pin-login.verify'));
        // A PIN still valid is not sent again, so it does not count
        $send('a@example.com')->assertRedirect(route('pin-login.verify'));
        $send('b@example.com')->assertRedirect(route('pin-login.verify'));
        $send('c@example.com')->assertRedirect(route('login'));
        $this->assertSame(__('ig-user::pin_login.limit'), session('errors')?->first());

        Notification::assertCount(2);
        $this->assertDatabaseMissing('pin_logins', ['email' => 'c@example.com']);
    }

    public function test_tries_of_emails_are_limited_per_visitor()
    {
        Notification::fake();
        config(['ig-common.throttle.mode' => 'log', 'ig-common.throttle.budgets.pin-login-lookup.limit' => 2]);
        User::factory()->create(['email' => 'known@example.com']);
        $try = function (string $email): ?string {
            session()->forget('errors');
            $this->from(route('login'))->post(route('pin-login.form'), ['email' => $email]);

            return session('errors')?->first();
        };

        $this->assertSame(__('ig-user::messages.login.notfound'), $try('a@example.com'));
        $this->assertSame(__('ig-user::messages.login.notfound'), $try('b@example.com'));

        // The answer no longer tells one from the other
        $this->assertSame(__('ig-user::pin_login.limit'), $try('c@example.com'));
        $this->assertSame(__('ig-user::pin_login.limit'), $try('known@example.com'));
        Notification::assertNothingSent();

        $this->travel(61)->minutes();
        $this->assertNull($try('known@example.com'));
    }

    public function test_who_is_signed_in_cannot_ask_for_a_pin_nor_verify_one()
    {
        Notification::fake();
        $known = User::factory()->create(['email' => 'known@example.com']);
        $user = User::factory()->create();
        PinLogin::create(['user_id' => $known->id, 'email' => $known->email, 'pin' => '12345678', 'expires_at' => now()->addMinutes(5)]);
        $this->actingAs($user)->withSession([PinLogin::SESSION_KEY => $known->email]);

        // The same answer for an email with an account and without one
        foreach (['known@example.com', 'unknown@example.com'] as $email) {
            $this->post(route('pin-login.form'), ['email' => $email])->assertRedirect('/')->assertSessionHasNoErrors();
        }
        $this->get(route('pin-login.verify'))->assertRedirect('/');
        $this->post(route('pin-login.verify.submit'), ['pin' => 'IG-12345678'])->assertRedirect('/');

        Notification::assertNothingSent();
        $this->assertTrue($user->is(auth()->user()));
    }

    public function test_send_pin_with_register_does_not_create_user_yet()
    {
        Notification::fake();

        $response = $this->post(route('pin-login.form'), [
            'email' => 'newuser@example.com',
            'register' => 'true',
        ]);

        $response->assertRedirect(route('pin-login.verify'));
        $response->assertSessionHas(PinLogin::SESSION_KEY, 'newuser@example.com');
        $this->assertDatabaseMissing('users', [
            'email' => 'newuser@example.com',
        ]);
        $this->assertDatabaseHas('pin_logins', [
            'email' => 'newuser@example.com',
            'user_id' => null,
            'register' => true,
        ]);
        Notification::assertCount(1);
    }

    public function test_resend_pin_for_pending_registration()
    {
        Notification::fake();

        $this->travel(-2)->minutes();
        PinLogin::create([
            'email' => 'newuser@example.com',
            'pin' => '11111111',
            'expires_at' => now()->addMinutes(10),
            'register' => true,
        ]);
        $this->travelBack();

        $response = $this->withSession([PinLogin::SESSION_KEY => 'newuser@example.com'])->post(route('pin-login.form'), [
            'resend' => '1',
            'register' => 'false',
        ]);

        $response->assertRedirect(route('pin-login.verify'));
        $response->assertSessionHas(PinLogin::SESSION_KEY, 'newuser@example.com');
        $this->assertDatabaseCount('pin_logins', 1);
        $this->assertDatabaseHas('pin_logins', [
            'email' => 'newuser@example.com',
            'user_id' => null,
            'register' => true,
        ]);
        $this->assertDatabaseMissing('users', ['email' => 'newuser@example.com']);
    }

    public function test_verify_pin_registers_user()
    {
        Event::fake();

        PinLogin::create([
            'email' => 'newuser@example.com',
            'pin' => '12345678',
            'expires_at' => now()->addMinutes(10),
            'register' => true,
        ]);

        $response = $this->withSession([PinLogin::SESSION_KEY => 'newuser@example.com'])->post(route('pin-login.verify.submit'), [
            'pin' => '12345678',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('users', [
            'email' => 'newuser@example.com',
            'name' => 'Newuser',
        ]);
        $this->assertAuthenticatedAs(User::where('email', 'newuser@example.com')->first());
        $this->assertDatabaseCount('pin_logins', 0);
        Event::assertDispatched(Registered::class);
    }

    public function test_verify_pin_does_not_register_without_register_flag()
    {
        PinLogin::create([
            'email' => 'newuser@example.com',
            'pin' => '12345678',
            'expires_at' => now()->addMinutes(10),
            'register' => false,
        ]);

        $response = $this->withSession([PinLogin::SESSION_KEY => 'newuser@example.com'])->post(route('pin-login.verify.submit'), [
            'pin' => '12345678',
        ]);

        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors();
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'newuser@example.com']);
    }

    public function test_expired_pin_does_not_register_user()
    {
        PinLogin::create([
            'email' => 'newuser@example.com',
            'pin' => '12345678',
            'expires_at' => now()->subMinute(),
            'register' => true,
        ]);

        $response = $this->withSession([PinLogin::SESSION_KEY => 'newuser@example.com'])->post(route('pin-login.verify.submit'), [
            'pin' => '12345678',
        ]);

        $response->assertRedirect();
        $response->assertSessionHasErrors();
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'newuser@example.com']);
    }

    public function test_send_pin_without_register_does_not_create_user()
    {
        $response = $this->post(route('pin-login.form'), [
            'email' => 'newuser@example.com',
            'register' => 'false',
        ]);

        $response->assertRedirect();
        $response->assertSessionHasErrors();
        $this->assertDatabaseMissing('users', [
            'email' => 'newuser@example.com',
        ]);
    }

    public function test_verify_pin_success()
    {
        $user = User::factory()->create(['email' => 'test@example.com']);
        PinLogin::create([
            'user_id' => $user->id,
            'email' => $user->email,
            'pin' => '12345678',
            'expires_at' => now()->addMinutes(10),
            'register' => false,
        ]);

        $response = $this->withSession([PinLogin::SESSION_KEY => 'test@example.com'])->post(route('pin-login.verify.submit'), [
            'pin' => '12345678',
        ]);

        $response->assertRedirect();
        $this->assertAuthenticatedAs($user);
        $this->assertInstanceOf(User::class, auth()->user());
        $this->assertDatabaseMissing('pin_logins', ['user_id' => $user->id]);
    }

    public function test_verify_pin_keeps_the_person_signed_in()
    {
        $user = User::factory()->create(['email' => 'test@example.com']);
        PinLogin::create([
            'user_id' => $user->id,
            'email' => $user->email,
            'pin' => '12345678',
            'expires_at' => now()->addMinutes(10),
            'register' => false,
        ]);

        $response = $this->withSession([PinLogin::SESSION_KEY => 'test@example.com'])->post(route('pin-login.verify.submit'), [
            'pin' => '12345678',
        ]);

        $response->assertRedirect();
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull(auth()->user()->getRememberToken());
        $response->assertCookie(auth()->guard()->getRecallerName());
    }

    public function test_verify_pin_expired()
    {
        $user = User::factory()->create(['email' => 'test@example.com']);
        PinLogin::create([
            'user_id' => $user->id,
            'email' => $user->email,
            'pin' => '12345678',
            'expires_at' => now()->subMinutes(1),
            'register' => false,
        ]);

        $response = $this->withSession([PinLogin::SESSION_KEY => 'test@example.com'])->post(route('pin-login.verify.submit'), [
            'pin' => '12345678',
        ]);

        $response->assertRedirect();
        $response->assertSessionHasErrors();
        $this->assertGuest();
    }

    public function test_verify_pin_invalid()
    {
        $user = User::factory()->create(['email' => 'test@example.com']);
        PinLogin::create([
            'user_id' => $user->id,
            'email' => $user->email,
            'pin' => '12345678',
            'expires_at' => now()->addMinutes(10),
            'register' => false,
        ]);

        $response = $this->withSession([PinLogin::SESSION_KEY => 'test@example.com'])->post(route('pin-login.verify.submit'), [
            'pin' => '87654321',
        ]);

        $response->assertRedirect();
        $response->assertSessionHasErrors();
        $this->assertGuest();
    }

    public function test_verify_pin_of_another_address_is_refused()
    {
        Log::spy();
        $owner = User::factory()->create(['email' => 'owner@example.com']);
        $other = User::factory()->create(['email' => 'other@example.com']);
        PinLogin::create([
            'user_id' => $owner->id,
            'email' => $owner->email,
            'pin' => '12345678',
            'expires_at' => now()->addMinutes(10),
            'register' => false,
        ]);

        $response = $this->withSession([PinLogin::SESSION_KEY => 'other@example.com'])->post(route('pin-login.verify.submit'), [
            'pin' => '12345678',
        ]);

        $response->assertSessionHasErrors();
        $this->assertGuest();
        $this->assertDatabaseHas('pin_logins', ['email' => 'owner@example.com']);
        Log::shouldHaveReceived('warning')->with('Invalid PIN login attempt', ['user_id' => $other->id])->once();
    }

    public function test_verify_pin_without_an_address_is_refused()
    {
        $user = User::factory()->create(['email' => 'test@example.com']);
        PinLogin::create([
            'user_id' => $user->id,
            'email' => $user->email,
            'pin' => '12345678',
            'expires_at' => now()->addMinutes(10),
            'register' => false,
        ]);

        $this->post(route('pin-login.verify.submit'), ['pin' => '12345678'])->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_verify_pin_matches_the_address_in_any_case()
    {
        $user = User::factory()->create(['email' => 'test@example.com']);
        PinLogin::create([
            'user_id' => $user->id,
            'email' => $user->email,
            'pin' => '12345678',
            'expires_at' => now()->addMinutes(10),
            'register' => false,
        ]);

        $this->withSession([PinLogin::SESSION_KEY => 'Test@Example.com'])->post(route('pin-login.verify.submit'), ['pin' => '12345678']);

        $this->assertAuthenticatedAs($user);
    }

    public function test_show_pin_verify()
    {
        $response = $this->withSession([PinLogin::SESSION_KEY => 'test@example.com'])->get(route('pin-login.verify'));
        $response->assertStatus(200);
        $response->assertViewIs('ig-common::layouts.base');
        $response->assertViewHas('view', 'pin-verify');
    }

    public function test_show_pin_verify_without_an_address_redirects_to_login()
    {
        $this->get(route('pin-login.verify'))->assertRedirect(route('login'));
    }

    public function test_verify_form_carries_no_address()
    {
        $response = $this->withSession([PinLogin::SESSION_KEY => 'test@example.com'])->get(route('pin-login.verify'));

        $response->assertDontSee('test@example.com');
    }

    public function test_resend_without_an_address_redirects_to_login()
    {
        Notification::fake();

        $this->post(route('pin-login.form'), ['resend' => '1'])->assertRedirect(route('login'));

        Notification::assertNothingSent();
    }

    public function test_resend_ignores_a_posted_address()
    {
        Notification::fake();
        User::factory()->create(['email' => 'test@example.com']);
        User::factory()->create(['email' => 'other@example.com']);

        $this->withSession([PinLogin::SESSION_KEY => 'test@example.com'])->post(route('pin-login.form'), [
            'email' => 'other@example.com',
            'resend' => '1',
        ]);

        $this->assertDatabaseHas('pin_logins', ['email' => 'test@example.com']);
        $this->assertDatabaseMissing('pin_logins', ['email' => 'other@example.com']);
    }

    public function test_verify_pin_success_forgets_the_address()
    {
        $user = User::factory()->create(['email' => 'test@example.com']);
        PinLogin::create([
            'user_id' => $user->id,
            'email' => $user->email,
            'pin' => '12345678',
            'expires_at' => now()->addMinutes(10),
        ]);

        $this->withSession([PinLogin::SESSION_KEY => 'test@example.com'])
            ->post(route('pin-login.verify.submit'), ['pin' => '12345678'])
            ->assertSessionMissing(PinLogin::SESSION_KEY);
    }

    public function test_pin_email_has_no_link()
    {
        Notification::fake();
        Storage::fake('root')->put('VERSION', '1.0.0');
        $user = User::factory()->create(['email' => 'test@example.com']);

        $this->post(route('pin-login.form'), ['email' => 'test@example.com']);

        Notification::assertSentTo($user, PinLoginNotification::class, function (PinLoginNotification $notification, array $channels, object $notifiable) {
            $mail = (string) $notification->toMail($notifiable)->render();

            return str_contains($mail, User::formatPin((string) PinLogin::where('email', 'test@example.com')->value('pin')))
                && ! str_contains($mail, '/pin-login');
        });
    }

    public function test_the_sent_pin_has_eight_digits_and_a_shorter_one_is_refused()
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'test@example.com']);

        $this->post(route('pin-login.form'), ['email' => 'test@example.com']);

        $pin = PinLogin::firstOrFail()->pin;
        $this->assertMatchesRegularExpression('/^\d{8}$/', $pin);
        $this->assertSame('IG-0123-4567', User::formatPin('01234567'));

        $this->post(route('pin-login.verify.submit'), ['pin' => substr($pin, 0, 6)])->assertSessionHasErrors('pin');
        $this->assertGuest();

        $this->post(route('pin-login.verify.submit'), ['pin' => $pin])->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($user);
    }

    public function test_the_verify_page_has_a_box_for_every_digit()
    {
        $page = $this->withSession([PinLogin::SESSION_KEY => 'test@example.com'])->get(route('pin-login.verify'));

        $this->assertSame(8, substr_count((string) $page->getContent(), 'class="pin-input-box"'));
    }

    public function test_register_redirects_to_login()
    {
        $response = $this->get(route('register'));
        $response->assertRedirect(route('login'));
    }

    public function test_pin_login_redirects_to_login()
    {
        $response = $this->get(route('pin-login'));
        $response->assertRedirect(route('login'));
    }

    public function test_send_pin_keeps_a_valid_pin_without_sending_it_again()
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'test@example.com']);
        $this->createPin($user, minutesAgo: 5);

        $response = $this->post(route('pin-login.form'), [
            'email' => 'test@example.com',
        ]);

        $response->assertRedirect(route('pin-login.verify'));
        $response->assertSessionHas(PinLogin::SESSION_KEY, 'test@example.com');
        $response->assertSessionHasNoErrors();
        $response->assertSessionMissing('success');
        $this->assertDatabaseHas('pin_logins', ['email' => 'test@example.com', 'pin' => '11111111']);
        Notification::assertNothingSent();
    }

    public function test_resend_within_a_minute_is_throttled()
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'test@example.com']);
        $this->createPin($user, minutesAgo: 0);

        $response = $this->withSession([PinLogin::SESSION_KEY => 'test@example.com'])->post(route('pin-login.form'), [
            'resend' => '1',
        ]);

        $response->assertRedirect(route('pin-login.verify'));
        $response->assertSessionHasErrors();
        Notification::assertNothingSent();
    }

    public function test_blocked_emails_keep_the_person_on_the_email_form()
    {
        Notification::fake();
        User::factory()->create(['email' => 'test@example.com']);
        config(['ig-common.email_rule_in_tests' => true, 'app.env' => 'production', 'mail.default' => 'log']);

        $this->from(route('login'))->post(route('pin-login.form'), ['email' => 'test@example.com'])
            ->assertRedirect(route('login'))
            ->assertSessionHas('warning', __('ig-common::messages.mail.not_sent'))
            ->assertSessionMissing('success');

        Notification::assertNothingSent();
        $this->assertSame(0, PinLogin::count());
    }

    public function test_resend_sends_the_valid_pin_again()
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'test@example.com']);
        $this->createPin($user, minutesAgo: 2);
        $expiresAt = PinLogin::firstOrFail()->expires_at;

        $response = $this->withSession([PinLogin::SESSION_KEY => 'test@example.com'])->post(route('pin-login.form'), [
            'resend' => '1',
        ]);

        $response->assertRedirect(route('pin-login.verify'));
        $response->assertSessionHas('success');
        $pinLogin = PinLogin::firstOrFail();
        $this->assertSame('11111111', $pinLogin->pin);
        $this->assertTrue($expiresAt->equalTo($pinLogin->expires_at));
        Notification::assertSentTo($user, PinLoginNotification::class);
    }

    public function test_wrong_tries_from_any_connection_cancel_the_pin()
    {
        Log::spy();
        $user = User::factory()->create(['email' => 'test@example.com']);
        $this->createPin($user, minutesAgo: 0);

        foreach (range(1, 4) as $connection) {
            $this->verifyPin('99999999', $connection);
            $this->assertSame(__('ig-user::pin_login.invalid'), session('errors')?->first());
        }
        $this->verifyPin('99999999', 5);
        $this->assertSame(__('ig-user::pin_login.canceled'), session('errors')?->first());

        $this->verifyPin('11111111', 6);
        $this->assertSame(__('ig-user::pin_login.canceled'), session('errors')?->first());
        $this->assertGuest();
        Log::shouldHaveReceived('warning')->with('PIN login canceled after too many tries', ['user_id' => $user->id])->once();
    }

    public function test_the_last_allowed_try_signs_in()
    {
        $user = User::factory()->create(['email' => 'test@example.com']);
        $this->createPin($user, minutesAgo: 0);

        foreach (range(1, 4) as $connection) {
            $this->verifyPin('99999999', $connection);
        }
        $this->verifyPin('11111111', 5);

        $this->assertAuthenticatedAs($user);
    }

    public function test_a_new_pin_works_after_the_old_one_is_canceled()
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'test@example.com']);
        $this->createPin($user, minutesAgo: 0);
        foreach (range(1, 5) as $connection) {
            $this->verifyPin('99999999', $connection);
        }

        $this->travel(2)->minutes();
        $this->withSession([PinLogin::SESSION_KEY => 'test@example.com'])->post(route('pin-login.form'), ['resend' => '1'])
            ->assertSessionHas('success');
        $this->verifyPin(PinLogin::firstOrFail()->pin, 6);

        $this->assertAuthenticatedAs($user);
    }

    public function test_a_new_pin_can_be_requested_right_after_a_cancel()
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'test@example.com']);
        $this->createPin($user, minutesAgo: 2);
        foreach (range(1, 5) as $connection) {
            $this->verifyPin('99999999', $connection);
        }

        $this->withSession([PinLogin::SESSION_KEY => 'test@example.com'])->post(route('pin-login.form'), ['resend' => '1'])
            ->assertSessionHas('success');

        Notification::assertSentTo($user, PinLoginNotification::class);
    }

    public function test_resending_a_valid_pin_keeps_its_wrong_tries()
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'test@example.com']);
        $this->createPin($user, minutesAgo: 2);
        foreach (range(1, 4) as $connection) {
            $this->verifyPin('99999999', $connection);
        }

        $this->withSession([PinLogin::SESSION_KEY => 'test@example.com'])->post(route('pin-login.form'), ['resend' => '1'])
            ->assertSessionHas('success');
        $this->verifyPin('99999999', 5);
        $this->verifyPin('11111111', 6);

        $this->assertGuest();
        $this->assertSame(__('ig-user::pin_login.canceled'), session('errors')?->first());
    }

    public function test_a_mixed_case_address_does_not_reset_the_tries_of_a_valid_pin()
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'test@example.com']);
        $this->createPin($user, minutesAgo: 2);
        foreach (range(1, 4) as $connection) {
            $this->verifyPin('99999999', $connection);
        }

        User::sendPinLogin('Test@Example.com', resend: true);
        $this->verifyPin('99999999', 5);
        $this->verifyPin('11111111', 6);

        $this->assertGuest();
    }

    public function test_pin_emails_of_a_pending_registration_are_limited()
    {
        Notification::fake();
        foreach (range(1, 6) as $connection) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.$connection"])
                ->post(route('pin-login.form'), ['email' => 'new@example.com', 'register' => '1']);
            $this->travel(11)->minutes();
        }

        $this->assertSame(__('ig-user::pin_login.email_limit'), session('errors')?->first());
        Notification::assertCount(5);
    }

    public function test_pin_emails_are_limited_per_address()
    {
        Notification::fake();
        Log::spy();
        $user = User::factory()->create(['email' => 'test@example.com']);
        $send = fn (int $connection) => $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.$connection"])
            ->withSession([PinLogin::SESSION_KEY => 'test@example.com'])
            ->post(route('pin-login.form'), ['resend' => '1']);

        foreach (range(1, 5) as $connection) {
            $send($connection)->assertSessionHas('success');
            $this->travel(2)->minutes();
        }
        $send(6);
        $this->assertSame(__('ig-user::pin_login.email_limit'), session('errors')?->first());
        $send(7);
        Notification::assertCount(5);
        Log::shouldHaveReceived('warning')->with('PIN login email limit reached', ['user_id' => $user->id])->once();

        $this->travel(1)->hours();
        $send(8);
        Notification::assertCount(6);
    }

    public function test_wrong_tries_without_a_valid_pin_log_no_cancel()
    {
        Log::spy();
        User::factory()->create(['email' => 'test@example.com']);

        foreach (range(1, 5) as $connection) {
            $this->verifyPin('99999999', $connection);
        }

        $this->assertSame(__('ig-user::pin_login.canceled'), session('errors')?->first());
        Log::shouldNotHaveReceived('warning', fn (string $message) => str_contains($message, 'canceled'));
    }

    public function test_a_new_pin_starts_a_fresh_count()
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'test@example.com']);
        $this->createPin($user, minutesAgo: 9);
        foreach (range(1, 4) as $connection) {
            $this->verifyPin('99999999', $connection);
        }

        $this->travel(2)->minutes();
        $this->post(route('pin-login.form'), ['email' => 'test@example.com']);
        foreach (range(5, 8) as $connection) {
            $this->verifyPin('wrong!', $connection);
        }
        $this->verifyPin(PinLogin::firstOrFail()->pin, 9);

        $this->assertAuthenticatedAs($user);
    }

    public function test_accent_variants_of_an_address_share_its_tries()
    {
        // MySQL compares this way by default
        DB::connection()->getPdo()->sqliteCreateCollation('accentless', fn (string $a, string $b): int => Str::ascii($a) <=> Str::ascii($b));
        foreach (['users', 'pin_logins'] as $table) {
            Schema::table($table, fn (Blueprint $table) => $table->string('email')->collation('accentless')->change());
        }
        $user = User::factory()->create(['email' => 'test@example.com']);
        $this->createPin($user, minutesAgo: 0);

        foreach (['tést', 'tèst', 'têst', 'tešt', 'test'] as $connection => $name) {
            $this->verifyPin('99999999', $connection + 1, "$name@example.com");
        }
        $this->verifyPin('11111111', 6);

        $this->assertGuest();
        $this->assertSame(__('ig-user::pin_login.canceled'), session('errors')?->first());
    }

    public function test_pin_tries_from_one_ipv6_network_share_a_limit()
    {
        $this->freezeTime();
        $user = User::factory()->create(['email' => 'test@example.com']);
        $this->createPin($user, minutesAgo: 0);

        // Each try is for another email, so only the limit per connection can refuse
        foreach (range(1, 5) as $host) {
            $this->verifyPinFrom("2001:db8:0:1::$host", '99999999', "other$host@example.com");
        }

        $this->verifyPinFrom('2001:db8:0:1:ffff::6', '11111111');
        $this->assertGuest();

        $this->verifyPinFrom('2001:db8:0:2::1', '11111111');
        $this->assertAuthenticatedAs($user);
    }

    public function test_wrong_pins_of_all_visitors_together_make_recaptcha_required()
    {
        $this->setFailedPinBudget('enforce');
        $recaptcha = $this->mock(RecaptchaV3::class);
        $recaptcha->shouldReceive('isEnabled')->andReturn(true);
        $recaptcha->shouldReceive('verify')->once()->with('token', null, 'pin_login_verify_submit')->andReturn(true);
        $user = User::factory()->create(['email' => 'test@example.com']);
        $this->createPin($user, minutesAgo: 0);

        $this->createOtherPins(2);

        $this->verifyPin('99999999', 1, 'other1@example.com');
        $this->assertSame(__('ig-user::pin_login.invalid'), session('errors')?->first());
        $this->verifyPin('99999999', 2, 'other2@example.com');

        $this->verifyPin('11111111', 3);
        $this->assertSame(__('recaptchav3::messages.not-loaded'), session('errors')?->first('g-recaptcha-response'));
        $this->assertGuest();

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.3'])
            ->withSession([PinLogin::SESSION_KEY => 'test@example.com'])
            ->post(route('pin-login.verify.submit'), ['pin' => '11111111', 'g-recaptcha-response' => 'token']);
        $this->assertAuthenticatedAs($user);
    }

    public function test_the_verify_form_fetches_its_token_for_the_action_the_controller_checks()
    {
        $recaptcha = $this->mock(RecaptchaV3::class);
        $recaptcha->shouldReceive('isEnabled')->andReturn(true);
        $recaptcha->shouldReceive('initJs', 'livewire', 'field', 'notice')->andReturn('');
        $recaptcha->shouldReceive('script')->andReturnUsing(fn (string $action) => "[action:$action]");

        $this->withSession([PinLogin::SESSION_KEY => 'test@example.com'])
            ->get(route('pin-login.verify'))
            ->assertSee('[action:pin_login_verify_submit]', false);
    }

    public function test_the_shared_limit_on_wrong_pins_can_only_log()
    {
        $this->setFailedPinBudget('log');

        $this->assertPinWorksWithoutRecaptchaAfterWrongOnes();
    }

    public function test_no_limit_on_wrong_pins_never_requires_recaptcha()
    {
        $this->setFailedPinBudget('enforce');
        config(['ig-user.pin_failed_limit' => 0, 'ig-common.throttle.budgets.pin-login-failed.limit' => 0]);

        $this->assertPinWorksWithoutRecaptchaAfterWrongOnes();
    }

    public function test_throttling_switched_off_never_requires_recaptcha()
    {
        $this->setFailedPinBudget('enforce');
        config(['ig-common.throttle.mode' => 'off']);

        $this->assertPinWorksWithoutRecaptchaAfterWrongOnes();
    }

    public function test_only_wrong_tries_of_a_valid_pin_count_toward_the_shared_limit()
    {
        $this->setFailedPinBudget('enforce');
        config(['ig-common.throttle.budgets.pin-login-failed.limit' => 1]);
        $expired = User::factory()->create(['email' => 'expired@example.com']);
        $this->createPin($expired, minutesAgo: 11);
        $this->createPin(User::factory()->create(['email' => 'test@example.com']), minutesAgo: 0);

        $this->verifyPin('99999999', 1, 'unknown@example.com');
        $this->verifyPin('11111111', 2, 'expired@example.com');
        $this->verifyPin('11111111', 3);
        $this->assertAuthenticated();
        $this->assertFalse(Throttle::isSpent('pin-login-failed'));

        auth()->logout();
        $this->createOtherPins(1);
        $this->verifyPin('99999999', 4, 'other1@example.com');
        $this->assertTrue(Throttle::isSpent('pin-login-failed'));
    }

    #[TestWith([null, 30])]
    #[TestWith(['0', 30])]
    #[TestWith(['30', 90])]
    public function test_the_shared_limits_on_pin_emails_stay_above_the_one_per_visitor(?string $perVisitor, int $shared)
    {
        if ($perVisitor !== null) {
            $_SERVER['AUTH_PIN_EMAIL_LIMIT'] = $perVisitor;
        }

        try {
            $config = require __DIR__ . '/../../config/ig-user.php';
        } finally {
            unset($_SERVER['AUTH_PIN_EMAIL_LIMIT']);
        }

        $this->assertSame([$shared, $shared], [$config['pin_sent_limit'], $config['pin_sent_new_limit']]);
    }

    public function test_a_partly_declared_pin_budget_keeps_the_other_defaults()
    {
        config(['ig-common.throttle.budgets.pin-login-failed' => ['limit' => 50]]);

        Closure::bind(fn () => $this->registerPinBudgets(), new LaravelUserServiceProvider($this->app), LaravelUserServiceProvider::class)();

        $this->assertSame(
            ['limit' => 50, 'per' => 3600, 'scope' => 'shared', 'mode' => 'enforce'],
            config('ig-common.throttle.budgets.pin-login-failed'),
        );
    }

    public function test_pin_emails_of_all_visitors_together_raise_the_recaptcha_score()
    {
        Notification::fake();
        config(['recaptchav3.score' => 0.5]);
        $this->setSentPinBudget('pin-login-sent', 2);
        $recaptcha = $this->mock(RecaptchaV3::class);
        $recaptcha->shouldReceive('isEnabled')->andReturn(true);
        $recaptcha->shouldReceive('verify')->with('token', null, 'pin_login_form')->twice()->andReturn(true);
        $recaptcha->shouldReceive('verify')->with('token', null, 'pin_login_form', 0.7)->twice()->andReturn(false, true);
        $users = User::factory()->count(3)->create();

        $this->sendPin($users[0]->email, 1);
        $this->sendPin($users[1]->email, 2);
        Notification::assertCount(2);

        $this->sendPin($users[2]->email, 3);
        $this->assertSame(__('ig-user::pin_login.sent_limit'), session('errors')?->first('g-recaptcha-response'));
        Notification::assertCount(2);

        $this->sendPin($users[2]->email, 4);
        Notification::assertCount(3);
    }

    public function test_the_raised_recaptcha_score_stays_within_reach()
    {
        config(['recaptchav3.score' => 0.8]);
        $this->setSentPinBudget('pin-login-sent', 1);
        Throttle::hit('pin-login-sent');
        $recaptcha = $this->mock(RecaptchaV3::class);
        $recaptcha->shouldReceive('isEnabled')->andReturn(true);
        $recaptcha->shouldReceive('verify')->once()->with('token', null, 'pin_login_form', 0.9)->andReturn(false);

        $this->sendPin('test@example.com', 1);
    }

    public function test_pin_emails_of_all_visitors_together_stop_new_accounts_but_not_existing_ones()
    {
        Notification::fake();
        $this->setSentPinBudget('pin-login-sent-new', 2);
        $user = User::factory()->create();

        $this->sendPin($user->email, 1);
        $this->sendPin('new1@example.com', 2);
        $this->sendPin('new2@example.com', 3);
        Notification::assertCount(3);

        $this->sendPin('new3@example.com', 4);
        $this->assertSame(__('ig-user::pin_login.sent_limit'), session('errors')?->first());
        $this->assertDatabaseMissing('pin_logins', ['email' => 'new3@example.com']);

        config(['services.google.enabled' => true]);
        $this->sendPin('new3@example.com', 5);
        $this->assertStringContainsString('Google', (string) session('errors')?->first());

        // Its code is still valid, so nothing is sent
        $this->sendPin('new1@example.com', 6)->assertRedirect(route('pin-login.verify'));
        Notification::assertCount(3);

        $this->sendPin(User::factory()->create()->email, 7);
        Notification::assertCount(4);

        $this->travel(61)->minutes();
        $this->sendPin('new3@example.com', 8);
        Notification::assertCount(5);
    }

    public function test_only_sent_pin_emails_count_toward_the_shared_limits()
    {
        Notification::fake();
        $this->setSentPinBudget('pin-login-sent', 2);
        $this->setSentPinBudget('pin-login-sent-new', 2);

        $this->sendPin('unknown@example.com', 1, register: false);
        foreach (range(2, 4) as $connection) {
            $this->sendPin('new@example.com', $connection);
        }

        Notification::assertCount(1);
        $this->assertFalse(Throttle::isSpent('pin-login-sent'));
        $this->assertFalse(Throttle::isSpent('pin-login-sent-new'));
    }

    public function test_a_pin_email_the_application_sends_itself_ignores_the_shared_limits()
    {
        Notification::fake();
        foreach (['pin-login-sent', 'pin-login-sent-new'] as $budget) {
            $this->setSentPinBudget($budget, 1);
            Throttle::hit($budget);
        }

        User::sendPinLogin(User::factory()->create()->email);
        User::sendPinLogin('new@example.com', register: true);

        Notification::assertCount(2);
    }

    public function test_no_limits_on_pin_emails_refuse_no_one()
    {
        Notification::fake();
        $this->setSentPinBudget('pin-login-sent', 0);
        $this->setSentPinBudget('pin-login-sent-new', 0);
        $recaptcha = $this->mock(RecaptchaV3::class);
        $recaptcha->shouldReceive('isEnabled')->andReturn(true);
        $recaptcha->shouldReceive('verify')->times(3)->with('token', null, 'pin_login_form')->andReturn(true);

        foreach (range(1, 3) as $number) {
            $this->sendPin("new$number@example.com", $number);
        }

        Notification::assertCount(3);
    }

    public function test_a_zero_limit_of_a_declared_budget_turns_the_limit_per_visitor_off()
    {
        Notification::fake();
        config(['ig-user.pin_email_limit' => 1, 'ig-user.pin_lookup_limit' => 1]);
        $this->setSentPinBudget('pin-login-email', 0);
        $this->setSentPinBudget('pin-login-lookup', 0);

        foreach (range(1, 3) as $number) {
            $this->sendPin("new$number@example.com", connection: 1);
        }

        Notification::assertCount(3);
    }

    public function test_a_resend_counts_and_is_refused_to_a_new_account_once_the_limit_is_reached()
    {
        Notification::fake();
        $this->setSentPinBudget('pin-login-sent-new', 2);
        $resend = fn (int $connection) => $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.$connection"])
            ->withSession([PinLogin::SESSION_KEY => 'new@example.com'])
            ->post(route('pin-login.form'), ['resend' => '1', 'g-recaptcha-response' => 'token']);

        $this->sendPin('new@example.com', 1);
        $this->travel(2)->minutes();
        $resend(2)->assertSessionHas('success');
        $this->assertTrue(Throttle::isSpent('pin-login-sent-new'));

        $this->travel(2)->minutes();
        $resend(3);
        $this->assertSame(__('ig-user::pin_login.sent_limit'), session('errors')?->first());
        Notification::assertCount(2);
    }

    public function test_a_pin_email_that_fails_to_send_does_not_count()
    {
        $this->setSentPinBudget('pin-login-sent', 1);
        Notification::shouldReceive('route')->andThrow(new RuntimeException('Mailer down'));

        $this->sendPin('new@example.com', 1);

        $this->assertSame(__('ig-user::messages.unexpected'), session('errors')?->first());
        $this->assertFalse(Throttle::isSpent('pin-login-sent'));
    }

    public function test_a_valid_pin_is_found_in_any_case_of_its_email()
    {
        Notification::fake();
        $this->setSentPinBudget('pin-login-sent-new', 1);
        $this->sendPin('new@example.com', 1);

        $this->sendPin('New@Example.com', 2)->assertRedirect(route('pin-login.verify'));
    }

    private function setSentPinBudget(string $budget, int $limit): void
    {
        config(['ig-common.throttle.mode' => 'log', "ig-common.throttle.budgets.$budget.limit" => $limit]);
        foreach (Provider::cases() as $provider) {
            config(["services.$provider->value.enabled" => false]);
        }
    }

    private function sendPin(string $email, int $connection, bool $register = true): TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.$connection"])
            ->post(route('pin-login.form'), ['email' => $email, 'register' => $register ? 'true' : 'false', 'g-recaptcha-response' => 'token']);
    }

    private function assertPinWorksWithoutRecaptchaAfterWrongOnes(): void
    {
        $this->mock(RecaptchaV3::class)->shouldReceive('isEnabled')->andReturn(true);
        $user = User::factory()->create(['email' => 'test@example.com']);
        $this->createPin($user, minutesAgo: 0);
        $this->createOtherPins(3);

        foreach (range(1, 3) as $connection) {
            $this->verifyPin('99999999', $connection, "other$connection@example.com");
        }

        $this->verifyPin('11111111', 4);
        $this->assertAuthenticatedAs($user);
    }

    private function createOtherPins(int $count): void
    {
        foreach (range(1, $count) as $number) {
            $this->createPin(User::factory()->create(['email' => "other$number@example.com"]), minutesAgo: 0);
        }
    }

    private function setFailedPinBudget(string $mode): void
    {
        config([
            'ig-common.throttle.mode' => 'log',
            'ig-common.throttle.budgets.pin-login-failed.limit' => 2,
            'ig-common.throttle.budgets.pin-login-failed.mode' => $mode,
        ]);
    }

    private function verifyPin(string $pin, int $connection, string $email = 'test@example.com'): void
    {
        $this->verifyPinFrom("10.0.0.$connection", $pin, $email);
    }

    private function verifyPinFrom(string $address, string $pin, string $email = 'test@example.com'): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => $address])
            ->withSession([PinLogin::SESSION_KEY => $email])
            ->post(route('pin-login.verify.submit'), ['pin' => $pin]);
    }

    private function createPin(User $user, int $minutesAgo): void
    {
        $this->travel(-$minutesAgo)->minutes();
        PinLogin::create([
            'user_id' => $user->id,
            'email' => $user->email,
            'pin' => '11111111',
            'expires_at' => now()->addMinutes(10),
            'register' => false,
        ]);
        $this->travelBack();
    }
}
