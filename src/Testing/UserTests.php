<?php

namespace InternetGuru\LaravelUser\Testing;

use App\Models\User;
use Closure;
use Illuminate\Auth\SessionGuard;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Notification;
use InternetGuru\LaravelUser\Exceptions\InstanceMembershipException;
use InternetGuru\LaravelUser\Http\Controllers\InstanceInvitationController;
use InternetGuru\LaravelUser\Models\PinLogin;
use InternetGuru\LaravelUser\Models\UserInstanceRequest;
use InternetGuru\LaravelUser\Models\UserInstanceRole;
use InternetGuru\LaravelUser\Notifications\InstanceInvitationNotification;
use InternetGuru\LaravelUser\Notifications\PinLoginNotification;
use InternetGuru\LaravelUser\Support\ApplicationMemberships;
use InternetGuru\LaravelUser\Support\InstanceMemberships;
use InternetGuru\LaravelUser\Support\Instances;

/**
 * Pest tests every application built on laravel-user should pass. Register the HTTP tests from a feature test file
 * and the browser tests from a file in tests/Browser:
 *
 *     UserTests::register(demo: false);
 *     UserTests::registerBrowser(demo: false);
 *     UserTests::registerInstances(fn () => Restaurant::factory()->create());
 */
class UserTests
{
    public static function register(bool $demo = false): void
    {
        describe('laravel-user login', function () use ($demo) {
            it('renders the login form', function () use ($demo) {
                $response = $this->get(route('login'))->assertOk()->assertSee('section-login', false);

                $demo
                    ? $response->assertSee('<select', false)->assertSee('name="email"', false)
                    : $response->assertSee('type="email"', false)->assertDontSee('id="remember_check"', false)->assertSee('id="register_check"', false);
            });

            it('redirects the registration page and guests on a protected page to the login', function () {
                $this->get('/register')->assertRedirect(route('login'));
                $this->get(route('users.index'))->assertRedirect(route('login'));
            });

            it('sends a signed-in user away from the login', function () {
                $this->actingAs(User::factory()->create())->get(route('login'))->assertRedirect();
            });

            it('restores a remembered sign-in once the session has ended', function () {
                $user = UserTests::rememberedUser();

                $this->withCookie(auth()->guard()->getRecallerName(), UserTests::recaller($user, $user->getRememberToken()))
                    ->get(route('login'))
                    ->assertRedirect();

                $this->assertAuthenticatedAs($user);
            });

            it('keeps a visitor whose remembered sign-in has ended a guest', function () {
                $user = UserTests::rememberedUser();

                $this->withCookie(auth()->guard()->getRecallerName(), UserTests::recaller($user, str_repeat('b', 60)))
                    ->get(route('login'))
                    ->assertOk();

                $this->assertGuest();
            });

            if ($demo) {
                it('signs in a demo user picked from the list', function () {
                    $user = User::factory()->withRole(User::roles()::MANAGER)->create();

                    $this->post(route('login'), ['email' => $user->email])->assertRedirect();

                    $this->assertAuthenticatedAs($user);
                });
            } else {
                it('refuses an unknown address unless it registers', function () {
                    $this->from(route('login'))->post(route('pin-login.form'), ['email' => 'unknown@example.com'])
                        ->assertRedirect(route('login'))
                        ->assertSessionHasErrors();

                    $this->post(route('pin-login.form'), ['email' => 'unknown@example.com', 'register' => '1'])
                        ->assertRedirect(route('pin-login.verify'));
                });

                it('e-mails the PIN without a link', function () {
                    Notification::fake();

                    $this->post(route('pin-login.form'), ['email' => 'new@example.com', 'register' => '1']);

                    Notification::assertSentOnDemand(PinLoginNotification::class, function (PinLoginNotification $notification, array $channels, object $notifiable) {
                        $mail = (string) $notification->toMail($notifiable)->render();

                        return preg_match('/' . preg_quote(User::PIN_PREFIX, '/') . '\d{4}-\d{4}/', $mail)
                            && ! str_contains($mail, '/pin-login');
                    });
                });
            }
        });

        describe('laravel-user access', function () {
            it('lists users for a manager and refuses the lowest role', function () {
                $this->actingAs(User::factory()->withRole(User::roles()::MANAGER)->create())
                    ->get(route('users.index'))->assertOk()->assertSee('section-user-list', false);

                $this->actingAs(User::factory()->withRole(UserTests::lowestRole())->create())
                    ->get(route('users.index'))->assertForbidden();
            });

            it('shows a user detail to a manager', function () {
                $user = User::factory()->withRole(UserTests::lowestRole())->create();

                $this->actingAs(User::factory()->withRole(User::roles()::MANAGER)->create())
                    ->get(route('users.show', $user))
                    ->assertOk()
                    ->assertSee('section-user-detail', false)
                    ->assertSee($user->email);
            });
        });

        describe('laravel-user invitations', function () {
            it('lets a manager invite someone to a role in the application', function () {
                Notification::fake();
                $manager = User::factory()->withRole(User::roles()::MANAGER)->create();
                $role = app(ApplicationMemberships::class)->invitableRoles($manager)[0] ?? null;
                if ($role === null) {
                    $this->markTestSkipped('The application lets no manager invite.');
                }
                $invited = User::factory()->withRole(UserTests::lowestRole())->create(['email' => 'invited@example.com']);

                $this->actingAs($manager)
                    ->post(route('users.invitations.store'), ['email' => 'invited@example.com', 'role' => $role->value])
                    ->assertSessionHasNoErrors();

                $link = Crypt::decryptString(session(InstanceInvitationController::LINK_FLASH_KEY)['url']);
                $this->actingAs($invited)->get($link)->assertRedirect(route('instances.invitation.show'));
                $this->actingAs($invited)->post(route('instances.invitation.accept'))->assertSessionHasNoErrors();

                expect($invited->refresh()->role)->toBe($role);
            });
        });
    }

    public static function registerBrowser(bool $demo = false): void
    {
        if ($demo) {
            it('signs in a demo user picked from the list', function () {
                $user = User::factory()->withRole(User::roles()::MANAGER)->create(['logged_at' => now()->subDay()]);

                $page = visit(route('login'))
                    ->select('.section-login select[name="email"]', $user->email)
                    ->click('.section-login [data-testid="submit-button"]');

                UserTests::waitFor($page, fn () => parse_url($page->url(), PHP_URL_PATH) !== '/login')
                    ->assertPathIsNot('/login')
                    ->assertNoJavascriptErrors();

                expect($user->refresh()->logged_at->isToday())->toBeTrue();
            });
        }

        if (! $demo) {
            describe('laravel-user PIN login', function () {
                it('signs in once the e-mailed PIN is typed digit by digit', function () {
                    $user = User::factory()->create(['logged_at' => null]);

                    $page = UserTests::sendPin($user->email)
                        ->typeSlowly('.pin-input-box:first-child', PinLogin::where('email', $user->email)->value('pin'));

                    UserTests::leaveVerification($page)
                        ->assertPathIsNot('/pin-login/verify')
                        ->assertNoJavascriptErrors();

                    expect($user->refresh()->logged_at)->not->toBeNull();
                });

                it('creates the account of a registering address once its PIN is verified', function () {
                    $page = UserTests::sendPin('new@example.com', register: true)
                        ->typeSlowly('.pin-input-box:first-child', PinLogin::where('email', 'new@example.com')->value('pin'));

                    UserTests::leaveVerification($page)->assertPathIsNot('/pin-login/verify');

                    expect(User::where('email', 'new@example.com')->exists())->toBeTrue();
                });

                it('signs in once the PIN is pasted as the e-mail shows it', function () {
                    $user = User::factory()->create(['logged_at' => null]);

                    $page = UserTests::sendPin($user->email);
                    $pin = json_encode(User::formatPin(PinLogin::where('email', $user->email)->value('pin')));
                    // Firefox empties the data of a ClipboardEvent made by a script
                    $page->script("document.querySelector('.pin-input-box').dispatchEvent(Object.assign(new Event('paste', { bubbles: true, cancelable: true }), { clipboardData: { getData: () => $pin } }))");

                    UserTests::leaveVerification($page)
                        ->assertPathIsNot('/pin-login/verify')
                        ->assertNoJavascriptErrors();

                    expect($user->refresh()->logged_at)->not->toBeNull();
                });

                it('keeps a wrong PIN on the verification page with an error', function () {
                    $user = User::factory()->create(['logged_at' => null]);

                    $page = UserTests::sendPin($user->email)->typeSlowly('.pin-input-box:first-child', '00000000');

                    UserTests::waitFor($page, fn () => $page->script('document.querySelector(\'[data-testid="system-message-danger"]\') !== null'))
                        ->assertPathIs('/pin-login/verify')
                        ->assertVisible('@system-message-danger');

                    expect($user->refresh()->logged_at)->toBeNull();
                });
            });
        }

        describe('laravel-user detail', function () {
            it('lets a manager rename a user in place', function () {
                $user = User::factory()->withRole(UserTests::lowestRole())->create(['name' => 'Old Name']);
                $this->actingAs(User::factory()->withRole(User::roles()::MANAGER)->create());

                visit(route('users.show', $user))
                    ->click('.section-user-detail dt:first-of-type button')
                    ->type('.section-user-detail input[name="name"]', 'New Name')
                    ->click('.section-user-detail form:has(input[name="name"]) button[type="submit"]')
                    ->assertVisible('@system-message-success')
                    ->assertSeeIn('.section-user-detail', 'New Name')
                    ->assertNoJavascriptErrors();

                expect($user->refresh()->name)->toBe('New Name');
            });

            it('keeps a refused value in its open field with the error and no toast', function () {
                $this->withExceptionHandling();
                $user = User::factory()->withRole(UserTests::lowestRole())->create(['name' => 'Old Name']);
                $this->actingAs(User::factory()->withRole(User::roles()::MANAGER)->create());

                visit(route('users.show', $user))
                    ->click('.section-user-detail dt:first-of-type button')
                    ->type('.section-user-detail input[name="name"]', '...')
                    ->click('.section-user-detail form:has(input[name="name"]) button[type="submit"]')
                    ->assertVisible('@input-error-name')
                    ->assertValue('.section-user-detail input[name="name"]', '...')
                    ->assertAttribute('.section-user-detail input[name="name"]', 'aria-invalid', 'true')
                    ->assertMissing('@system-message-danger')
                    ->click('.section-user-detail dt:first-of-type button')
                    ->assertMissing('@input-error-name')
                    ->click('.section-user-detail dt:first-of-type button')
                    ->assertValue('.section-user-detail input[name="name"]', 'Old Name')
                    ->assertAttributeMissing('.section-user-detail input[name="name"]', 'aria-invalid')
                    ->assertMissing('@input-error-name')
                    ->assertNoJavascriptErrors();

                expect($user->refresh()->name)->toBe('Old Name');
            });
        });
    }

    /** @param  Closure(): Model  $instance  creates an instance of a model listed in `ig-user.instance_models` */
    public static function registerInstances(Closure $instance): void
    {
        describe('laravel-user instance roles', function () use ($instance) {
            it('keeps a role in an instance apart from the role in the application', function () use ($instance) {
                $model = $instance();
                $member = UserTests::instanceMember($model, User::roles()::MANAGER);
                $manager = User::factory()->withRole(User::roles()::MANAGER)->create();

                expect($member->isManagerPlusIn($model))->toBeTrue()
                    ->and($member->isManagerPlus())->toBeFalse()
                    ->and($manager->isManagerPlusIn($model))->toBeFalse()
                    ->and($manager->can('manageMembers', [UserInstanceRole::class, $model]))->toBeFalse()
                    ->and($member->instanceRole($instance()))->toBeNull();
            });

            it('shows the members of an instance to its manager only', function () use ($instance) {
                $model = $instance();
                $manager = UserTests::instanceMember($model, User::roles()::MANAGER);
                $member = UserTests::instanceMember($model, Instances::roles()[0]);

                $this->get(Instances::route('members.index', $model))->assertRedirect(route('login'));
                $this->actingAs($member)->get(Instances::route('members.index', $model))->assertForbidden();
                $this->actingAs($manager)->get(Instances::route('members.index', $model))
                    ->assertOk()
                    ->assertSee('data-testid="instance-members"', false)
                    ->assertSeeText($member->email);
            });

            it('never leaves an instance without a manager', function () use ($instance) {
                $model = $instance();
                $manager = UserTests::instanceMember($model, User::roles()::MANAGER);
                $membership = UserInstanceRole::query()->forInstance($model)->where('user_id', $manager->id)->firstOrFail();

                $this->actingAs($manager)
                    ->post(Instances::route('members.remove', $model, ['membership' => $membership->id]))
                    ->assertSessionHasErrors();

                expect($manager->isManagerIn($model))->toBeTrue();
            });

            it('lets a user ask to join and a manager confirm the request', function () use ($instance) {
                Notification::fake();
                $model = $instance();
                $manager = UserTests::instanceMember($model, User::roles()::MANAGER);
                $user = User::factory()->withRole(UserTests::lowestRole())->create();
                $role = Instances::joinRoles()[0];

                $this->actingAs($user)->post(Instances::route('requests.store', $model))->assertSessionHasNoErrors();
                $request = UserInstanceRequest::query()->forInstance($model)->where('user_id', $user->id)->firstOrFail();

                expect($user->isMemberOf($model))->toBeFalse();

                $this->actingAs($manager)
                    ->post(Instances::route('requests.approve', $model, ['joinRequest' => $request->id]), ['request_role' => $role->value])
                    ->assertSessionHasNoErrors();

                expect(UserInstanceRole::query()->forInstance($model)->where('user_id', $user->id)->value('role'))->toBe($role);
            });

            it('lets an invited person join once, through a link that hides its secret', function () use ($instance) {
                Notification::fake();
                $model = $instance();
                $manager = UserTests::instanceMember($model, User::roles()::MANAGER);
                $role = Instances::invitationRoles()[0];
                [, $link] = app(InstanceMemberships::class)->invite($model, 'invited@example.com', $role, $manager);
                parse_str((string) parse_url($link, PHP_URL_QUERY), $query);
                // The invited address itself, which is who may accept in a demo too
                $invited = User::factory()->withRole(UserTests::lowestRole())->create(['email' => 'invited@example.com']);

                Notification::assertSentOnDemand(InstanceInvitationNotification::class);
                $this->get($link)->assertRedirect(route('instances.invitation.show'));
                $this->get(route('instances.invitation.show'))
                    ->assertOk()
                    ->assertSee('data-testid="instance-invitation"', false)
                    ->assertDontSee($query['token']);

                $this->actingAs($invited)->post(route('instances.invitation.accept'))->assertSessionHasNoErrors();

                expect($invited->isMemberOf($model))->toBeTrue()
                    ->and($invited->refresh()->role)->toBe(UserTests::lowestRole());

                $late = User::factory()->withRole(UserTests::lowestRole())->create();
                expect(fn () => app(InstanceMemberships::class)->accept($query['token'], $late))
                    ->toThrow(InstanceMembershipException::class);
            });
        });
    }

    /** An account with the lowest role in the application and the given role in the instance. */
    public static function instanceMember(Model $instance, mixed $role): User
    {
        $user = User::factory()->withRole(self::lowestRole())->create();
        app(InstanceMemberships::class)->add($instance, $user, $role);

        return $user;
    }

    /**
     * The lowest role, which a manager may see and edit; an application may swap the enum for one without CUSTOMER.
     */
    public static function rememberedUser(): User
    {
        $user = User::factory()->create();
        $user->setRememberToken(str_repeat('a', 60));
        $user->save();

        return $user;
    }

    public static function recaller(User $user, string $token): string
    {
        $guard = auth()->guard();
        assert($guard instanceof SessionGuard);

        return $user->getAuthIdentifier() . '|' . $token . '|' . $guard->hashPasswordForCookie($user->getAuthPassword());
    }

    public static function lowestRole(): mixed
    {
        return collect(User::roles()::cases())->sortBy(fn ($role) => $role->level())->first();
    }

    /**
     * Wait for the PIN input to submit itself and the browser to leave the verification page.
     */
    public static function leaveVerification(mixed $page): mixed
    {
        return self::waitFor($page, fn () => parse_url($page->url(), PHP_URL_PATH) !== '/pin-login/verify');
    }

    /**
     * Poll through the browser's own wait, which keeps the in-process server answering, unlike sleep().
     */
    public static function waitFor(mixed $page, callable $condition, float $seconds = 5): mixed
    {
        for ($waited = 0; $waited < $seconds && ! $condition(); $waited += 0.1) {
            $page->wait(0.1);
        }

        return $page;
    }

    /**
     * Ask for a PIN on the login page and land on the verification page.
     */
    public static function sendPin(string $email, bool $register = false): mixed
    {
        Notification::fake();

        $page = visit(route('login', $register ? ['register' => 'true'] : []))
            ->type('.section-login input[name="email"]', $email)
            ->click('.section-login [data-testid="submit-button"]')
            ->assertPathIs('/pin-login/verify')
            ->assertVisible('.pin-input');

        // Alpine focuses the first PIN box 50 ms after it starts, which moves the cursor back if typing has begun
        return self::waitFor($page, fn () => $page->script('(() => { if (! document.querySelector(".pin-input")?._x_dataStack) return false; window.pinReadyAt ??= performance.now(); return performance.now() - window.pinReadyAt > 100; })()'));
    }
}
