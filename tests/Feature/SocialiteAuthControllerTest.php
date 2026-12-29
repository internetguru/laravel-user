<?php

namespace Tests\Feature\Http\Controllers;

use App\Models\User;
use Exception;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use InternetGuru\LaravelUser\Enums\Provider;
use InternetGuru\LaravelUser\Enums\ProviderAction;
use InternetGuru\LaravelUser\Http\Controllers\SocialiteAuthController;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use Tests\TestCase;

class SocialiteAuthControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_handle_provider_action_login_required()
    {
        $controller = new SocialiteAuthController;
        $request = Request::create('/socialite/google/disconnect', 'GET');
        $response = $controller->handleProviderAction('google', 'disconnect', $request);

        $this->assertTrue(session()->has('errors'));
        $this->assertEquals(__('ig-user::messages.login.required'), session('errors')->first());
    }

    public function test_handle_provider_action_login_forbidden()
    {
        $user = User::factory()->create();
        Auth::login($user);

        $controller = new SocialiteAuthController;
        $request = Request::create('/socialite/google/login', 'GET');
        $response = $controller->handleProviderAction('google', 'login', $request);

        $this->assertTrue(session()->has('errors'));
        $this->assertEquals(__('ig-user::messages.login.forbidden'), session('errors')->first());
    }

    public function test_handle_provider_action_redirects_to_provider()
    {
        $controller = new SocialiteAuthController;
        $request = Request::create('/socialite/google/login', 'GET');
        $request->merge(['prev_url' => 'http://example.com']);

        $providerMock = Mockery::mock('overload:' . Socialite::class);
        $providerMock->shouldReceive('driver->with->redirect')->andReturn(redirect('http://example.com'));

        $response = $controller->handleProviderAction('google', 'login', $request);

        $this->assertEquals(302, $response->status());
        $this->assertEquals('http://example.com', $response->getTargetUrl());
    }

    private function mockProviderUser($createUser = true)
    {
        $id = rand(1000, 9999);
        $email = 'test@example.com';
        $name = 'Test User';

        if ($createUser) {
            $user = User::factory()->create(['email' => $email]);
            $user->socialites()->create(['provider' => 'google', 'provider_id' => $id, 'name' => $name]);
        }

        $providerUser = Mockery::mock(SocialiteUser::class);
        $providerUser->id = $id;
        $providerUser->email = $email;
        $providerUser->name = $name;
        $providerMock = Mockery::mock('overload:' . Socialite::class);
        $providerMock->shouldReceive('driver->stateless->user')->andReturn($providerUser);

        return $user ?? null;
    }

    /** Starts a sign-in and gives the key its provider is to return. */
    private function startAtProvider(string $provider, string $action): string
    {
        (new ReflectionMethod(SocialiteAuthController::class, 'issueState'))
            ->invoke(new SocialiteAuthController, Provider::from($provider), ProviderAction::from($action));

        return (string) array_key_last(session('ig-user.socialite_states'));
    }

    /** Returns as the gateway sends the person back, with the key their browser started with. */
    private function returnFromProvider(SocialiteAuthController $controller, string $provider, string $action, mixed $state = null): RedirectResponse
    {
        request()->query->set('state', $state ?? $this->startAtProvider($provider, $action));

        return $controller->handleProviderCallback($provider, $action);
    }

    private function assertRefused(string $provider, string $action, mixed $state): void
    {
        session()->forget('errors');
        $response = $this->returnFromProvider(new SocialiteAuthController, $provider, $action, $state);

        $this->assertEquals(__('ig-user::auth.error'), session('errors')?->first());
        $this->assertEquals(url('/'), $response->getTargetUrl());
    }

    public function test_the_provider_gets_the_return_address_with_a_key_of_its_own_for_each_start()
    {
        $states = [];
        $driver = Mockery::mock();
        $driver->shouldReceive('with')->andReturnUsing(function (array $parameters) use (&$states, $driver) {
            $states[] = urldecode($parameters['state']);

            return $driver;
        });
        $driver->shouldReceive('redirect')->andReturn(redirect('https://provider.example.com'));
        Mockery::mock('overload:' . Socialite::class)->shouldReceive('driver')->andReturn($driver);

        foreach (range(1, 12) as $tab) {
            (new SocialiteAuthController)->handleProviderAction('google', 'login', Request::create('/socialite/google/login'));
        }

        // The gateway accepts exactly this form
        $this->assertMatchesRegularExpression('~/socialite/google/login/callback\?state=[A-Za-z0-9]{40}$~', $states[0]);
        $this->assertCount(12, array_unique($states));
        $this->assertCount(10, session('ig-user.socialite_states'));
        $this->assertStringEndsWith((string) array_key_last(session('ig-user.socialite_states')), $states[11]);
    }

    public function test_sign_ins_started_in_two_tabs_both_return()
    {
        $user = $this->mockProviderUser();
        $first = $this->startAtProvider('google', 'login');
        $second = $this->startAtProvider('google', 'login');

        $this->returnFromProvider(new SocialiteAuthController, 'google', 'login', $first);
        $this->assertSame($user->id, Auth::id());
        Auth::logout();

        $this->returnFromProvider(new SocialiteAuthController, 'google', 'login', $second);
        $this->assertSame($user->id, Auth::id());
    }

    public function test_a_sign_in_canceled_in_one_tab_leaves_the_other_one()
    {
        $user = User::factory()->create(['email' => 'test@example.com']);
        $providerUser = (new SocialiteUser)->map(['id' => '4242', 'email' => $user->email, 'name' => 'Test User']);
        $driver = Mockery::mock();
        $driver->shouldReceive('stateless->user')->twice()->andReturnUsing(
            fn () => throw new Exception('Canceled'),
            fn () => $providerUser,
        );
        Mockery::mock('overload:' . Socialite::class)->shouldReceive('driver')->andReturn($driver);
        $canceled = $this->startAtProvider('google', 'login');
        $finished = $this->startAtProvider('google', 'login');

        $this->returnFromProvider(new SocialiteAuthController, 'google', 'login', $canceled);
        $this->assertGuest();
        $this->returnFromProvider(new SocialiteAuthController, 'google', 'login', $finished);
        $this->assertSame($user->id, Auth::id());
    }

    #[DataProvider('foreignStates')]
    public function test_a_return_this_browser_did_not_start_is_refused(mixed $state)
    {
        Mockery::mock('overload:' . Socialite::class)->shouldReceive('driver')->never();
        session(['auth_back' => 'https://forged.example.com']);
        $this->startAtProvider('google', 'login');

        $this->assertRefused('google', 'login', $state);
        $this->assertRefused('google', 'register', $state);
        $this->assertGuest();

        Auth::login($user = User::factory()->create());
        $this->assertRefused('google', 'connect', $state);
        $this->assertSame(0, $user->socialites()->count());
    }

    /** @return array<string, array{mixed}> */
    public static function foreignStates(): array
    {
        return [
            'no key' => [''],
            'a foreign key' => [str_repeat('a', 40)],
            'a list' => [['x']],
        ];
    }

    public function test_a_key_serves_only_the_provider_and_action_it_was_issued_for()
    {
        Mockery::mock('overload:' . Socialite::class)->shouldReceive('driver')->never();
        $key = $this->startAtProvider('google', 'login');

        $this->assertRefused('facebook', 'login', $key);
        $this->assertRefused('google', 'register', $key);
        Auth::login(User::factory()->create());
        $this->assertRefused('facebook', 'connect', $key);
        $this->assertRefused('google', 'connect', $key);
    }

    public function test_a_key_expires()
    {
        Mockery::mock('overload:' . Socialite::class)->shouldReceive('driver')->never();
        $key = $this->startAtProvider('google', 'login');

        $this->travel(31)->minutes();

        $this->assertRefused('google', 'login', $key);
    }

    public function test_a_key_works_once_and_also_within_the_whole_return_address()
    {
        $user = $this->mockProviderUser();
        $address = urlencode('https://example.com/socialite/google/login/callback?state=' . $this->startAtProvider('google', 'login'));

        $this->returnFromProvider(new SocialiteAuthController, 'google', 'login', $address);
        $this->assertSame($user->id, Auth::id());

        Auth::logout();
        $this->assertRefused('google', 'login', $address);
        $this->assertGuest();
    }

    public function test_handle_provider_callback_login()
    {
        $controller = new SocialiteAuthController;
        $request = Request::create('/socialite/google/login/callback', 'GET');

        $user = $this->mockProviderUser();
        $response = $this->returnFromProvider($controller, 'google', 'login');

        // test success login $user
        $this->assertEquals(302, $response->status());
        $this->assertEquals('http://localhost', $response->getTargetUrl());
        $this->assertEquals($user->id, Auth::id());
        $this->assertTrue(session()->has('success'));
    }

    public function test_login_with_unknown_identity_logs_no_provider_token()
    {
        Log::spy();
        $providerUser = new SocialiteUser;
        $providerUser->map(['id' => '4242', 'email' => 'nobody@example.com', 'name' => 'Nobody']);
        $providerUser->setToken('secret-token')->setRefreshToken('secret-refresh');
        $providerMock = Mockery::mock('overload:' . Socialite::class);
        $providerMock->shouldReceive('driver->stateless->user')->andReturn($providerUser);

        $this->returnFromProvider(new SocialiteAuthController, 'google', 'login');

        $this->assertGuest();
        Log::shouldHaveReceived('notice')->with('User not found', ['provider' => 'google', 'provider_id' => '4242'])->once();
    }

    public function test_handle_provider_callback_register()
    {
        $controller = new SocialiteAuthController;
        $request = Request::create('/socialite/google/register/callback', 'GET');

        // existing identity logs in instead of failing
        $user = $this->mockProviderUser();
        $response = $this->returnFromProvider($controller, 'google', 'register');

        $this->assertEquals(302, $response->status());
        $this->assertFalse(session()->has('errors'));
        $this->assertEquals($user->id, Auth::id());
        $this->assertTrue(session()->has('success'));

        // test success register $user
        $user->socialites()->delete();
        $user->delete();
        Auth::logout();
        $this->mockProviderUser(createUser: false);
        $response = $this->returnFromProvider($controller, 'google', 'register');

        $this->assertEquals(302, $response->status());
        $this->assertTrue(Auth::check());
        $this->assertTrue(session()->has('success'));
    }

    public function test_handle_provider_callback_register_logs_in_existing_email()
    {
        $controller = new SocialiteAuthController;

        $user = User::factory()->create(['email' => 'test@example.com']);

        $providerUser = Mockery::mock(SocialiteUser::class);
        $providerUser->id = rand(1000, 9999);
        $providerUser->email = 'test@example.com';
        $providerUser->name = 'Test User';
        $providerMock = Mockery::mock('overload:' . Socialite::class);
        $providerMock->shouldReceive('driver->stateless->user')->andReturn($providerUser);

        $response = $this->returnFromProvider($controller, 'google', 'register');

        $this->assertEquals(302, $response->status());
        $this->assertFalse(session()->has('errors'));
        $this->assertEquals($user->id, Auth::id());
        $this->assertEquals(1, $user->socialites()->where('provider_id', $providerUser->id)->count());
    }

    public function test_handle_provider_callback_login_matches_email_in_any_case()
    {
        $controller = new SocialiteAuthController;

        $user = User::factory()->create(['email' => 'test@example.com']);

        $providerUser = Mockery::mock(SocialiteUser::class);
        $providerUser->id = rand(1000, 9999);
        $providerUser->email = 'Test@Example.com';
        $providerUser->name = 'Test User';
        $providerMock = Mockery::mock('overload:' . Socialite::class);
        $providerMock->shouldReceive('driver->stateless->user')->andReturn($providerUser);

        $response = $this->returnFromProvider($controller, 'google', 'login');

        $this->assertEquals(302, $response->status());
        $this->assertEquals($user->id, Auth::id());
        $this->assertEquals('test@example.com', $user->socialites()->first()->email);
    }

    public function test_handle_provider_callback_register_stores_email_lowercase()
    {
        $controller = new SocialiteAuthController;

        $providerUser = Mockery::mock(SocialiteUser::class);
        $providerUser->id = rand(1000, 9999);
        $providerUser->email = 'New.User@Example.com';
        $providerUser->name = 'New User';
        $providerMock = Mockery::mock('overload:' . Socialite::class);
        $providerMock->shouldReceive('driver->stateless->user')->andReturn($providerUser);

        $this->returnFromProvider($controller, 'google', 'register');

        $this->assertEquals('new.user@example.com', Auth::user()->email);
    }

    public function test_handle_provider_callback_register_derives_name_from_email()
    {
        $controller = new SocialiteAuthController;

        $providerUser = Mockery::mock(SocialiteUser::class);
        $providerUser->id = rand(1000, 9999);
        $providerUser->email = 'jan.novak85@example.com';
        $providerUser->name = null;
        $providerMock = Mockery::mock('overload:' . Socialite::class);
        $providerMock->shouldReceive('driver->stateless->user')->andReturn($providerUser);

        $response = $this->returnFromProvider($controller, 'google', 'register');

        $this->assertEquals(302, $response->status());
        $this->assertTrue(Auth::check());
        $this->assertEquals('Jan Novak', Auth::user()->name);
        $this->assertEquals('Jan Novak', Auth::user()->socialites()->first()->name);
    }

    public function test_handle_provider_callback_register_replaces_blank_name()
    {
        $controller = new SocialiteAuthController;

        $providerUser = Mockery::mock(SocialiteUser::class);
        $providerUser->id = rand(1000, 9999);
        $providerUser->email = 'j.k.rowling@example.com';
        $providerUser->name = ' ';
        $providerMock = Mockery::mock('overload:' . Socialite::class);
        $providerMock->shouldReceive('driver->stateless->user')->andReturn($providerUser);

        $this->returnFromProvider($controller, 'seznam', 'register');

        $this->assertEquals('J. K. Rowling', Auth::user()->name);
    }

    public function test_handle_provider_callback_connect_derives_name_from_email()
    {
        $controller = new SocialiteAuthController;

        $user = User::factory()->create(['email' => 'owner@example.com']);
        Auth::login($user);

        $providerUser = Mockery::mock(SocialiteUser::class);
        $providerUser->id = rand(1000, 9999);
        $providerUser->email = 'jan.novak@example.com';
        $providerUser->name = null;
        $providerMock = Mockery::mock('overload:' . Socialite::class);
        $providerMock->shouldReceive('driver->stateless->user')->andReturn($providerUser);

        $response = $this->returnFromProvider($controller, 'google', 'connect');

        $this->assertEquals(302, $response->status());
        $this->assertEquals('Jan Novak', $user->socialites()->first()->name);
    }

    public function test_handle_provider_callback_connect()
    {
        $controller = new SocialiteAuthController;
        $request = Request::create('/socialite/google/connect/callback', 'GET');

        $providerUser = Mockery::mock(SocialiteUser::class);
        $providerUser->shouldReceive('getId')->andReturn('12345');
        $providerUser->shouldReceive('getEmail')->andReturn('test@example.com');
        $providerMock = Mockery::mock('overload:' . Socialite::class);
        $providerMock->shouldReceive('driver->stateless->user')->andReturn($providerUser);

        $response = $this->returnFromProvider($controller, 'google', 'connect');

        $this->assertTrue(session()->has('errors'));
        $this->assertEquals(__('ig-user::messages.login.required'), session('errors')->first());
    }

    public function test_handle_provider_callback_unexpected_exception()
    {
        $controller = new SocialiteAuthController;
        $request = Request::create('/socialite/google/login/callback', 'GET');

        $providerMock = Mockery::mock('overload:' . Socialite::class);
        $providerMock->shouldReceive('driver->stateless->user')->andThrow(new Exception('Unexpected error'));

        $response = $this->returnFromProvider($controller, 'google', 'login');

        $this->assertEquals(302, $response->status());
        $this->assertTrue(session()->has('errors'));
        $this->assertEquals(__('ig-user::auth.error'), session('errors')->first());
    }
}
