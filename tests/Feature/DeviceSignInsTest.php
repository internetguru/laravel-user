<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use InternetGuru\LaravelUser\Enums\Role;
use InternetGuru\LaravelUser\Models\UserDevice;
use InternetGuru\LaravelUser\Support\Browser;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ReadOnlyUserPolicy;
use Tests\TestCase;

class DeviceSignInsTest extends TestCase
{
    use RefreshDatabase;

    private const LINUX = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/159.0.0.0 Safari/537.36';

    private const IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_7 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) CriOS/159.0.8154.57 Mobile/15E148 Safari/604.1';

    private User $user;

    /** @var array<string, array<string, string>> */
    private array $cookies = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.demo' => false, 'auth.providers.users.model' => User::class, 'session.driver' => 'file', 'session.files' => sys_get_temp_dir()]);
        $this->user = User::factory()->withRole(Role::CUSTOMER)->create();
        $router = $this->app['router'];
        $router->middleware('web')->get('/sign-in', function () {
            auth()->login($this->user, remember: true);

            return 'signed in';
        });
        $router->middleware('web')->get('/sign-in-once', function () {
            auth()->login($this->user);

            return 'signed in';
        });
        $router->middleware(['web', 'auth'])->get('/private', fn () => auth()->user()->email);
        $router->middleware(['web', 'auth'])->post('/private', fn () => auth()->user()->email);
    }

    public function test_signing_out_on_one_device_keeps_the_other_signed_in()
    {
        $this->on('phone', 'get', '/sign-in', self::IPHONE);
        $this->on('computer', 'get', '/sign-in');

        $this->on('phone', 'get', route('logout'), self::IPHONE)->assertRedirect('/');

        $this->on('phone', 'get', '/private', self::IPHONE)->assertRedirect(route('login'));
        $this->on('computer', 'get', '/private')->assertOk();
        $this->endSession('computer');
        $this->on('computer', 'get', '/private')->assertOk();
        $this->assertSame([self::LINUX], UserDevice::query()->pluck('user_agent')->all());
    }

    public function test_signing_out_everywhere_else_ends_sessions_in_use_and_keeps_this_one()
    {
        $this->on('phone', 'get', '/sign-in', self::IPHONE);
        $this->on('computer', 'get', '/sign-in');
        $this->on('phone', 'get', '/private', self::IPHONE)->assertOk();

        $this->on('computer', 'post', route('users.sign-out-others', $this->user))->assertRedirect()->assertSessionHas('success');

        $this->on('phone', 'get', '/private', self::IPHONE)->assertRedirect(route('login'));
        $this->on('computer', 'get', '/private')->assertOk();
        $this->endSession('computer');
        $this->on('computer', 'get', '/private')->assertOk();
        $this->assertSame([self::LINUX], UserDevice::query()->pluck('user_agent')->all());
    }

    public function test_a_signed_out_device_cannot_return_by_its_remember_me_cookie()
    {
        $this->on('phone', 'get', '/sign-in', self::IPHONE);
        $this->on('computer', 'get', '/sign-in');
        $this->on('computer', 'post', route('users.sign-out-others', $this->user));

        $this->endSession('phone');

        $this->on('phone', 'get', '/private', self::IPHONE)->assertRedirect(route('login'));
    }

    public function test_an_action_from_a_signed_out_device_is_refused()
    {
        $this->on('phone', 'get', '/sign-in', self::IPHONE);
        $this->on('computer', 'get', '/sign-in');
        $this->on('computer', 'post', route('users.sign-out-others', $this->user));

        $this->on('phone', 'post', '/private', self::IPHONE)->assertRedirect(route('login'));
    }

    public function test_this_device_returns_when_an_earlier_request_wrote_the_old_session_back()
    {
        $this->on('computer', 'get', '/sign-in');
        $this->on('computer', 'post', route('users.sign-out-others', $this->user));
        $session = session();
        $session->put('ig-user.sign-in-key', str_repeat('0', 64));
        $session->save();

        $this->on('computer', 'post', '/private')->assertOk();
    }

    public function test_a_sign_in_without_remembering_outlives_a_later_sign_in_elsewhere()
    {
        $this->user->forceFill(['remember_token' => null])->save();
        $this->on('phone', 'get', '/sign-in-once', self::IPHONE);
        $this->on('computer', 'get', '/sign-in');

        $this->on('phone', 'get', '/private', self::IPHONE)->assertOk();
    }

    public function test_a_session_from_before_the_update_stays_signed_in_and_is_listed()
    {
        $this->on('computer', 'get', '/sign-in');
        UserDevice::query()->delete();
        session()->forget(['ig-user.sign-in-key', 'ig-user.device-recorded']);
        session()->save();
        unset($this->cookies['computer']['ig_device']);

        $this->on('computer', 'get', '/private')->assertOk();

        $this->assertNull(UserDevice::query()->sole()->signed_in_at);
    }

    public function test_a_device_is_one_row_across_its_sessions()
    {
        $this->travelTo('2027-01-01 10:00');
        $this->on('computer', 'get', '/sign-in');
        $this->endSession('computer');
        $this->travelTo('2027-01-05 10:00');

        $this->on('computer', 'get', '/private')->assertOk();

        $device = UserDevice::query()->sole();
        $this->assertSame('2027-01-01 10:00', $device->signed_in_at->format('Y-m-d H:i'));
        $this->assertSame('2027-01-05 10:00', $device->active_at->format('Y-m-d H:i'));
    }

    public function test_activity_is_recorded_every_few_minutes_only()
    {
        // Relative to the real time, by which the session files expire
        $this->freezeSecond();
        $start = now();
        $this->on('computer', 'get', '/sign-in');

        $this->travel(4)->minutes();
        $this->on('computer', 'get', '/private');
        $this->assertTrue($start->equalTo(UserDevice::query()->sole()->active_at));

        $this->travel(2)->minutes();
        $this->on('computer', 'get', '/private');
        $this->assertTrue($start->addMinutes(6)->equalTo(UserDevice::query()->sole()->active_at));
    }

    public function test_the_profile_lists_this_device_first()
    {
        $this->on('computer', 'get', '/sign-in');
        $this->travel(1)->minutes();
        $this->on('phone', 'get', '/sign-in', self::IPHONE);

        $this->on('computer', 'get', route('users.show', $this->user))
            ->assertOk()
            ->assertSeeInOrder(['Chrome on Linux', __('ig-user::user.devices.this'), __('ig-user::user.devices.sign-out-here'), 'Chrome on iPhone', __('ig-user::user.devices.sign-out')])
            ->assertDontSee(__('ig-user::user.devices.none'));
    }

    public function test_the_profile_says_when_no_other_device_is_signed_in()
    {
        $this->on('computer', 'get', '/sign-in');

        $this->on('computer', 'get', route('users.show', $this->user))
            ->assertOk()
            ->assertSee(__('ig-user::user.devices.none'))
            ->assertDontSee("igModal.open('sign-out-devices')", false);
    }

    public function test_a_session_from_before_the_update_is_ended_by_signing_out_elsewhere()
    {
        $this->on('phone', 'get', '/sign-in', self::IPHONE);
        session()->forget(['ig-user.sign-in-key', 'ig-user.device-recorded']);
        session()->save();
        $this->on('computer', 'get', '/sign-in');
        $this->on('computer', 'post', route('users.sign-out-others', $this->user));

        $this->on('phone', 'get', '/private', self::IPHONE)->assertRedirect(route('login'));
    }

    public function test_a_failed_record_of_the_activity_does_not_stop_the_page()
    {
        $this->on('computer', 'get', '/sign-in');
        Schema::drop('user_device_sessions');
        $this->travel(6)->minutes();

        $this->on('computer', 'get', '/private')->assertOk();
    }

    public function test_signing_out_works_without_the_list_of_devices()
    {
        $this->on('computer', 'get', '/sign-in');
        Schema::drop('user_device_sessions');

        $this->on('computer', 'get', route('logout'))->assertRedirect('/');

        $this->on('computer', 'get', '/private')->assertRedirect(route('login'));
    }

    public function test_requests_arriving_at_once_without_the_device_cookie_make_one_device()
    {
        $this->on('computer', 'get', '/sign-in');
        UserDevice::query()->delete();
        unset($this->cookies['computer']['ig_device']);
        $this->endSession('computer');
        $atOnce = $this->cookies['computer'];
        $header = ['Cookie' => auth()->guard()->getRecallerName() . '=encrypted-on-this-device'];

        foreach ([1, 2] as $request) {
            $this->cookies['computer'] = $atOnce;
            $this->withHeaders($header)->on('computer', 'get', '/private')->assertOk();
        }

        $this->assertSame(1, UserDevice::query()->count());
    }

    public function test_a_manager_sees_the_devices_of_an_account_and_signs_it_out_everywhere()
    {
        $this->on('phone', 'get', '/sign-in', self::IPHONE);
        $this->on('computer', 'get', '/sign-in');
        $manager = User::factory()->withRole(Role::MANAGER)->create();

        $this->actingAs($manager)->get(route('users.show', $this->user))
            ->assertOk()
            ->assertSee('Chrome on Linux')
            ->assertSee('Chrome on iPhone')
            ->assertDontSee(__('ig-user::user.devices.this'))
            ->assertDontSee(__('ig-user::user.devices.sign-out-here'));
        $this->actingAs($manager)->post(route('users.sign-out-everywhere', $this->user))->assertRedirect()->assertSessionHas('success');

        $this->assertSame(0, UserDevice::query()->where('user_id', $this->user->id)->count());
        $this->on('phone', 'get', '/private', self::IPHONE)->assertRedirect(route('login'));
        $this->endSession('computer');
        $this->on('computer', 'get', '/private')->assertRedirect(route('login'));
    }

    #[DataProvider('refusedRoles')]
    public function test_nobody_signs_out_an_account_they_may_not_manage(Role $role, Role $target)
    {
        $actor = User::factory()->withRole($role)->create();
        $account = User::factory()->withRole($target)->create(['remember_token' => str_repeat('a', 60)]);

        $this->actingAs($actor)->get(route('users.show', $account))->assertForbidden();
        $this->actingAs($actor)->post(route('users.sign-out-everywhere', $account))->assertForbidden();
        $this->assertSame(str_repeat('a', 60), $account->fresh()->getRememberToken());
    }

    /** @return array<string, array{Role, Role}> */
    public static function refusedRoles(): array
    {
        return [
            'manager over an admin' => [Role::MANAGER, Role::ADMIN],
            'supervisor over a customer' => [Role::SUPERVISOR, Role::CUSTOMER],
            'customer over a customer' => [Role::CUSTOMER, Role::CUSTOMER],
        ];
    }

    public function test_who_may_only_read_an_account_sees_no_devices()
    {
        $this->on('computer', 'get', '/sign-in');
        Gate::policy(User::class, ReadOnlyUserPolicy::class);

        $this->actingAs(User::factory()->withRole(Role::OPERATOR)->create())->get(route('users.show', $this->user))
            ->assertOk()
            ->assertDontSee('user-panel-devices', false);
    }

    public function test_an_admin_does_not_sign_themselves_out_everywhere()
    {
        $admin = User::factory()->withRole(Role::ADMIN)->create();

        $this->actingAs($admin)->post(route('users.sign-out-everywhere', $admin))->assertForbidden();
    }

    public function test_a_guest_cannot_sign_out_devices()
    {
        $this->post(route('users.sign-out-others', $this->user))->assertRedirect(route('login'));
    }

    public function test_a_demo_neither_lists_nor_signs_out_devices()
    {
        config(['app.demo' => true]);
        $this->on('computer', 'get', '/sign-in');

        $this->assertSame(0, UserDevice::query()->count());
        $this->on('computer', 'get', route('users.show', $this->user))->assertOk()->assertDontSee('user-panel-devices', false);
        $this->on('computer', 'post', route('users.sign-out-others', $this->user))->assertForbidden();
    }

    public function test_devices_unused_for_400_days_are_pruned()
    {
        $this->on('computer', 'get', '/sign-in');
        $this->travel(399)->days();
        $this->artisan('model:prune', ['--model' => [UserDevice::class]]);
        $this->assertSame(1, UserDevice::query()->count());

        $this->travel(2)->days();
        $this->artisan('model:prune', ['--model' => [UserDevice::class]]);
        $this->assertSame(0, UserDevice::query()->count());
    }

    #[DataProvider('browsers')]
    public function test_names_a_browser(string $userAgent, string $label)
    {
        $this->assertSame($label, (new Browser($userAgent))->label());
    }

    /** @return array<string, array{string, string}> */
    public static function browsers(): array
    {
        return [
            'chrome' => [self::LINUX, 'Chrome on Linux'],
            'chrome on iphone' => [self::IPHONE, 'Chrome on iPhone'],
            'safari' => ['Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/26.6 Safari/605.1.15', 'Safari on Mac'],
            'edge' => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/159.0.0.0 Safari/537.36 Edg/159.0.0.0', 'Edge on Windows'],
            'firefox' => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:162.0) Gecko/20100101 Firefox/162.0', 'Firefox on Windows'],
            'seznam' => ['Mozilla/5.0 (Linux; Android 16; SM-A546B) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/159.0.0.0 Mobile Safari/537.36 SznProhlizec/22.0.0a', 'Seznam on Android'],
            'unknown' => ['', 'Unknown browser'],
        ];
    }

    /** A request with the cookies the device got so far, as each device has its own session. */
    private function on(string $device, string $method, string $url, string $userAgent = self::LINUX): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->app['session']->forgetDrivers();
        $this->app->forgetInstance('session.store');
        $this->app['cookie']->flushQueuedCookies();
        $this->defaultCookies = $this->cookies[$device] ?? [];

        $response = $this->withHeader('User-Agent', $userAgent)->{$method}($url);

        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->isCleared()) {
                unset($this->cookies[$device][$cookie->getName()]);
            } else {
                $this->cookies[$device][$cookie->getName()] = $response->getCookie($cookie->getName())->getValue();
            }
        }

        return $response;
    }

    private function endSession(string $device): void
    {
        unset($this->cookies[$device][config('session.cookie')]);
    }
}
