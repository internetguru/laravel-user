<?php

namespace Tests\Feature\Http\Controllers;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use InternetGuru\LaravelUser\Http\Controllers\SocialiteAuthController;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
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

    /** Returns as the gateway sends the person back, with the key their browser started with. */
    private function returnFromProvider(SocialiteAuthController $controller, string $provider, string $action): RedirectResponse
    {
        session(['ig-user.socialite_state' => 'started-here']);
        request()->query->set('state', 'started-here');

        return $controller->handleProviderCallback($provider, $action);
    }

    public function test_the_provider_gets_the_return_address_with_a_key_kept_in_the_session()
    {
        $states = [];
        $driver = Mockery::mock();
        $driver->shouldReceive('with')->andReturnUsing(function (array $parameters) use (&$states, $driver) {
            $states[] = $parameters['state'];

            return $driver;
        });
        $driver->shouldReceive('redirect')->andReturn(redirect('https://provider.example.com'));
        Mockery::mock('overload:' . Socialite::class)->shouldReceive('driver')->andReturn($driver);

        foreach (range(1, 2) as $tab) {
            (new SocialiteAuthController)->handleProviderAction('google', 'login', Request::create('/socialite/google/login'));
        }

        $key = session('ig-user.socialite_state');
        $this->assertSame(40, strlen($key));
        $this->assertStringEndsWith("/socialite/google/login/callback?state=$key", urldecode($states[0]));
        $this->assertSame($states[0], $states[1]);
    }

    #[DataProvider('foreignStates')]
    public function test_a_return_this_browser_did_not_start_is_refused(?string $kept, ?string $given)
    {
        $user = $this->mockProviderUser();
        session(['ig-user.socialite_state' => $kept]);
        request()->query->set('state', $given);

        foreach (['login', 'register'] as $action) {
            (new SocialiteAuthController)->handleProviderCallback('google', $action);
            $this->assertGuest();
            $this->assertEquals(__('ig-user::auth.error'), session('errors')->first());
        }

        Auth::login($user);
        $user->socialites()->delete();
        (new SocialiteAuthController)->handleProviderCallback('google', 'connect');
        $this->assertSame(0, $user->socialites()->count());
    }

    /** @return array<string, array{?string, ?string}> */
    public static function foreignStates(): array
    {
        return [
            'nothing started, no state' => [null, null],
            'nothing started, empty state' => [null, ''],
            'nothing started, a state' => [null, 'foreign'],
            'started, no state' => ['started-here', null],
            'started, a foreign state' => ['started-here', 'foreign'],
        ];
    }

    public function test_a_key_works_once_and_also_within_the_whole_return_address()
    {
        $user = $this->mockProviderUser();
        session(['ig-user.socialite_state' => 'started-here']);
        request()->query->set('state', urlencode('https://example.com/socialite/google/login/callback?state=started-here'));

        (new SocialiteAuthController)->handleProviderCallback('google', 'login');
        $this->assertSame($user->id, Auth::id());

        Auth::logout();
        (new SocialiteAuthController)->handleProviderCallback('google', 'login');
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
        $providerMock->shouldReceive('driver->stateless->user')->andThrow(new \Exception('Unexpected error'));

        $response = $this->returnFromProvider($controller, 'google', 'login');

        $this->assertEquals(302, $response->status());
        $this->assertTrue(session()->has('errors'));
        $this->assertEquals(__('ig-user::auth.error'), session('errors')->first());
    }
}
