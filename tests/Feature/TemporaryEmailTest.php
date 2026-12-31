<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use InternetGuru\LaravelUser\Enums\Provider;
use InternetGuru\LaravelUser\Models\PinLogin;
use InternetGuru\LaravelUser\Models\UserInstanceInvitation;
use InternetGuru\LaravelUser\Rules\PermanentEmail;
use Laravel\Socialite\Two\User as SocialiteUser;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TemporaryEmailTest extends TestCase
{
    use RefreshDatabase;

    private const TEMPORARY = 'bot@guerrillamailblock.com';

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    #[DataProvider('emails')]
    public function test_the_rule_recognizes_temporary_emails(string $email, bool $temporary): void
    {
        $this->assertSame($temporary, PermanentEmail::isTemporary($email));
        $this->assertSame($temporary, validator(['email' => $email], ['email' => new PermanentEmail])->fails());
    }

    /** @return array<string, array{string, bool}> */
    public static function emails(): array
    {
        return [
            'temporary' => ['bot@mailnesia.com', true],
            'upper case' => ['Bot@MailNesia.COM', true],
            'subdomain' => ['bot@a.b.mailnesia.com', true],
            'trailing dot' => ['bot@mailnesia.com.', true],
            'full-width letters' => ['bot@ｍailnesia.com', true],
            'comment before the domain' => ['bot@(x)mailnesia.com', true],
            'comment after the domain' => ['bot@mailnesia.com(x)', true],
            'comment with an at sign' => ['bot@mailnesia.com(@gmail.com)', true],
            'nested comments' => ['bot@(a(b)c)mailnesia.com', true],
            'comment with an escaped parenthesis' => ['bot@(a\\)b)mailnesia.com', true],
            'spaces around' => [" bot@mailnesia.com \n", true],
            'no domain' => ['jan@', false],
            'only a dot for a domain' => ['jan@.', false],
            'only a comment for a domain' => ['jan@(x)', false],
            'empty domain after another one' => ['a@b@', false],
            'longer name of another owner' => ['jan@notmailnesia.com', false],
            'temporary domain before the at sign' => ['mailnesia.com@example.com', false],
            'seznam' => ['jan@seznam.cz', false],
            'gmail' => ['jan@gmail.com', false],
            'apple relay' => ['jan@privaterelay.appleid.com', false],
        ];
    }

    public function test_a_temporary_email_gets_no_pin(): void
    {
        $this->from(route('login'))->post(route('pin-login.form'), ['email' => self::TEMPORARY, 'register' => '1'])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['email' => __('ig-user::messages.register.temporary')])
            ->assertSessionMissing(PinLogin::SESSION_KEY);

        $this->assertDatabaseCount('pin_logins', 0);
        Notification::assertNothingSent();
    }

    #[DataProvider('disguisedEmails')]
    public function test_the_form_refuses_an_email_with_a_comment(string $email): void
    {
        $this->post(route('pin-login.form'), ['email' => $email, 'register' => '1'])->assertSessionHasErrors('email');

        $this->assertDatabaseCount('pin_logins', 0);
        Notification::assertNothingSent();
    }

    /** @return array<string, array{string}> */
    public static function disguisedEmails(): array
    {
        return [
            'temporary' => ['bot@(x)mailnesia.com'],
            'with an at sign' => ['bot@mailnesia.com(@gmail.com)'],
            'permanent' => ['jan@(x)example.com'],
        ];
    }

    #[DataProvider('usualEmails')]
    public function test_the_form_accepts_usual_emails(string $email): void
    {
        $this->post(route('pin-login.form'), ['email' => $email, 'register' => '1'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('pin-login.verify'));
    }

    /** @return array<string, array{string}> */
    public static function usualEmails(): array
    {
        return [
            'tag' => ['jan.novak+shop@example.com'],
            'apostrophe and digits' => ["o'neil_85@example.com"],
            'accented domain' => ['jan@háčkyčárky.cz'],
            'subdomain' => ['jan@mail.example.co.uk'],
        ];
    }

    public function test_a_pin_sent_before_does_not_open_an_account(): void
    {
        $this->createPin();

        $this->submitPin()->assertRedirect(route('login'))->assertSessionHasErrors();

        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_an_automatic_account_is_not_opened_by_pin(): void
    {
        $user = User::factory()->automatic()->create(['email' => self::TEMPORARY]);
        $this->post(route('pin-login.form'), ['email' => self::TEMPORARY])->assertSessionHasErrors('email');
        $this->createPin($user);

        $this->submitPin()->assertSessionHasErrors();

        $this->assertGuest();
        $this->assertTrue($user->refresh()->isAutomatic());
        Notification::assertNothingSent();
    }

    public function test_providers_open_no_account_for_a_temporary_email(): void
    {
        User::socialiteRegister(Provider::GOOGLE, $this->providerUser());
        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
        $this->assertSame(__('ig-user::messages.register.temporary'), session('errors')->first());

        $user = User::factory()->automatic()->create(['email' => self::TEMPORARY]);
        User::socialiteRegister(Provider::GOOGLE, $this->providerUser());
        User::socialiteLoginAndConnect(Provider::GOOGLE, $this->providerUser());

        $this->assertGuest();
        $this->assertTrue($user->refresh()->isAutomatic());
        $this->assertDatabaseCount('socialites', 0);
    }

    public function test_a_used_account_still_signs_in(): void
    {
        $user = User::factory()->create(['email' => self::TEMPORARY, 'logged_at' => now()->subMonth()]);
        $this->post(route('pin-login.form'), ['email' => self::TEMPORARY])->assertRedirect(route('pin-login.verify'));
        PinLogin::query()->update(['pin' => '12345678']);

        $this->submitPin()->assertSessionHasNoErrors();

        $this->assertAuthenticatedAs($user);
    }

    public function test_a_used_account_still_signs_in_through_a_provider(): void
    {
        $user = User::factory()->create(['email' => self::TEMPORARY, 'logged_at' => now()->subMonth()]);

        User::socialiteLoginAndConnect(Provider::GOOGLE, $this->providerUser());

        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseCount('socialites', 1);
    }

    public function test_an_invited_person_registers_by_pin(): void
    {
        $this->createInvitation();
        $this->post(route('pin-login.form'), ['email' => self::TEMPORARY, 'register' => '1'])
            ->assertRedirect(route('pin-login.verify'));
        PinLogin::query()->update(['pin' => '12345678']);

        $this->submitPin()->assertSessionHasNoErrors();

        $this->assertAuthenticatedAs(User::where('email', self::TEMPORARY)->firstOrFail());
    }

    public function test_only_a_pending_invitation_lets_a_temporary_email_in(): void
    {
        $invitation = $this->createInvitation();
        $this->assertFalse(User::refusesNewAccount('BOT@guerrillamailblock.com', null));

        $invitation->update(['revoked_at' => now()]);
        $this->assertTrue(User::refusesNewAccount(self::TEMPORARY, null));
    }

    public function test_the_refusal_can_be_turned_off(): void
    {
        config(['ig-user.refuse_temporary_emails' => false]);
        $this->assertTrue(validator(['email' => self::TEMPORARY], ['email' => new PermanentEmail])->passes());

        $this->post(route('pin-login.form'), ['email' => self::TEMPORARY, 'register' => '1'])
            ->assertRedirect(route('pin-login.verify'));

        $this->assertDatabaseHas('pin_logins', ['email' => self::TEMPORARY, 'register' => true]);

        User::socialiteRegister(Provider::GOOGLE, $this->providerUser());
        $this->assertAuthenticated();
    }

    private function createInvitation(): UserInstanceInvitation
    {
        return UserInstanceInvitation::create([
            'instance_type' => 'app',
            'instance_id' => '0',
            'email' => self::TEMPORARY,
            'role' => 'operator',
            'token_hash' => UserInstanceInvitation::hashToken('secret'),
            'expires_at' => now()->addDay(),
        ]);
    }

    private function createPin(?User $user = null): void
    {
        PinLogin::create([
            'user_id' => $user?->id,
            'email' => self::TEMPORARY,
            'pin' => '12345678',
            'expires_at' => now()->addMinutes(10),
            'register' => true,
        ]);
    }

    private function submitPin(): TestResponse
    {
        return $this->withSession([PinLogin::SESSION_KEY => self::TEMPORARY])
            ->post(route('pin-login.verify.submit'), ['pin' => '12345678']);
    }

    private function providerUser(): SocialiteUser
    {
        return (new SocialiteUser)->map(['id' => '42', 'name' => 'Bot Botson', 'email' => self::TEMPORARY]);
    }
}
