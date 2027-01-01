<?php

namespace Tests\Feature\Controllers;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use InternetGuru\LaravelUser\Enums\Role;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LoginControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.demo' => false]);
        // add machines index route
        $this->app['router']->middleware('auth')->get('/machines', fn () => 'machines')->name('machines.index');
    }

    public function test_remembered_sign_in_outlasts_the_session()
    {
        // As in an application, whose users are the package's
        config(['auth.providers.users.model' => User::class]);
        $user = User::factory()->create();
        auth()->login($user, remember: true);
        $recaller = $user->getAuthIdentifier() . '|' . $user->getRememberToken() . '|' . auth()->guard()->hashPasswordForCookie($user->getAuthPassword());
        // The session is gone, as after the browser or the phone's app closed
        session()->flush();
        $this->app['auth']->forgetGuards();

        $guard = auth()->guard();
        $guard->setRequest(Request::create('/', cookies: [$guard->getRecallerName() => $recaller]));

        $this->assertTrue($user->is($guard->user()));
        $this->assertTrue($guard->viaRemember());
    }

    public function test_show_login_form()
    {
        $response = $this->get(route('login'));
        $response->assertStatus(200);
        $response->assertViewIs('ig-common::layouts.base');
        $response->assertViewHas('view', 'login');
    }

    public function test_show_login_form_without_manager_forces_register_checkbox()
    {
        $response = $this->get(route('login'));
        $response->assertStatus(200);
        $response->assertSee('id="register_check"', false);
        $response->assertSeeInOrder(['id="register_check"', 'checked', 'disabled'], false);
    }

    public function test_show_login_form_with_manager_leaves_register_checkbox_optional()
    {
        User::factory()->withRole(Role::MANAGER)->create();

        $response = $this->get(route('login'));
        $response->assertStatus(200);

        $content = $response->getContent();
        $checkboxStart = strpos($content, 'id="register_check"');
        $labelEnd = strpos($content, '</label>', $checkboxStart);
        $checkboxHtml = substr($content, $checkboxStart, $labelEnd - $checkboxStart);

        $this->assertDoesNotMatchRegularExpression('/(?<!:)\bchecked\b/', $checkboxHtml);
        $this->assertDoesNotMatchRegularExpression('/\bdisabled\b/', $checkboxHtml);
    }

    public function test_show_login_form_renders_the_seznam_brand_mark_instead_of_a_font_awesome_fallback()
    {
        config(['services.seznam.enabled' => true]);

        $response = $this->get(route('login'));

        $response->assertStatus(200);
        $response->assertSee('<svg', false);
        $response->assertSee('fill="#C00"', false);
        $response->assertDontSee(config('services.seznam.icon'), false);
    }

    public function test_show_login_form_demo()
    {
        config(['app.demo' => true]);

        User::factory()->count(3)->create();
        $users = User::getDemoUsers();

        $response = $this->get(route('login'));
        $response->assertStatus(200);
        $response->assertViewIs('ig-common::layouts.base');
        $response->assertViewHas('view', 'login-demo');
        $response->assertViewHas('props', compact('users'));
    }

    public function test_demo_authenticate_success()
    {
        config(['app.demo' => true]);

        $user = User::factory()->withRole(Role::CUSTOMER)->create([
            'email' => 'test@example.com',
        ]);

        $response = $this->get(route('machines.index'));
        $response->assertRedirect('/login');

        $response = $this->post(route('login.authenticate'), [
            'email' => 'test@example.com',
            'prev_url' => route('machines.index'),
        ]);

        $this->assertEquals(auth()->user()->id, $user->id);
        $response->assertRedirect(route('machines.index') . '?lang=en');
    }

    public function test_demo_authenticate_prefers_intended_url_over_stale_prev_url()
    {
        config(['app.demo' => true]);

        $user = User::factory()->withRole(Role::CUSTOMER)->create([
            'email' => 'test@example.com',
        ]);

        // Guest hits a protected route directly; Laravel records this as the real intended URL.
        $response = $this->get(route('machines.index'));
        $response->assertRedirect('/login');

        // A stale prev_url (e.g. from unrelated navigation that touched the login page)
        // must not win over the genuinely intended URL.
        $response = $this->post(route('login.authenticate'), [
            'email' => 'test@example.com',
            'prev_url' => '/some-unrelated-page',
        ]);

        $this->assertEquals(auth()->user()->id, $user->id);
        $response->assertRedirect(route('machines.index') . '?lang=en');
    }

    public function test_the_sign_in_page_never_runs_nor_links_the_address_it_was_opened_from()
    {
        config(['services.google.enabled' => true]);
        User::factory()->withRole(Role::MANAGER)->create();

        $this->get(route('login'), ['Referer' => 'https://evil.example/p?a=${window.injected=1}'])
            ->assertOk()
            ->assertSee('btn-socialite-google', false)
            ->assertDontSee('evil.example')
            ->assertDontSee('${', false);
    }

    public function test_an_own_address_opened_before_the_sign_in_is_kept_as_text()
    {
        config(['services.google.enabled' => true]);

        $this->get(route('login'), ['Referer' => url('/machines?a=${window.injected=1}`')])
            ->assertOk()
            ->assertSee('btn-socialite-google', false)
            ->assertSee('prev_url=' . urlencode(url('/machines')), false)
            ->assertDontSee('`', false);
    }

    #[DataProvider('foreignAddresses')]
    public function test_nobody_is_sent_to_another_site_after_signing_in(string $address)
    {
        config(['app.demo' => true]);
        User::factory()->create(['email' => 'test@example.com']);

        $response = $this->post(route('login.authenticate'), ['email' => 'test@example.com', 'prev_url' => $address], ['Referer' => $address]);

        $this->assertAuthenticated();
        $this->assertSame('localhost', parse_url($response->headers->get('Location'), PHP_URL_HOST));
    }

    public static function foreignAddresses(): array
    {
        return [
            'another site' => ['https://evil.example/x'],
            'without a scheme' => ['//evil.example/x'],
            'a backslash' => ['/\\evil.example/x'],
            'a tab' => ["/\t/evil.example/x"],
            'this site as a prefix' => ['http://localhost.evil.example/x'],
            'this site as a user' => ['http://localhost@evil.example/x'],
            'another site as a user' => ['https://evil.example\\@localhost/x'],
            'another port' => ['http://localhost:8080/x'],
            'this site and a port as a user' => ['http://localhost:80@evil.example/x'],
            'in capitals' => ['HTTPS://EVIL.example/x'],
            'a script' => ['javascript:alert(1)'],
        ];
    }

    public function test_a_foreign_address_already_in_the_session_is_not_followed()
    {
        session(['auth_prev' => 'https://evil.example/x', 'auth_back' => 'https://evil.example/y']);

        $this->assertSame([null, '/'], User::getAuthSessions());
    }

    #[DataProvider('signInAddresses')]
    public function test_nobody_returns_to_the_sign_in(string $address)
    {
        config(['app.demo' => true]);
        User::factory()->create(['email' => 'test@example.com']);

        $response = $this->post(route('login.authenticate'), ['email' => 'test@example.com', 'prev_url' => $address]);

        $this->assertSame('/', parse_url($response->headers->get('Location'), PHP_URL_PATH) ?? '/');
    }

    public static function signInAddresses(): array
    {
        return [['/login'], ['/socialite/google/disconnect'], ['HTTP://LOCALHOST/login']];
    }

    public function test_own_addresses_are_kept()
    {
        foreach (['/', '/machines?a=1', 'http://localhost', 'http://localhost/machines', 'http://localhost?a=1'] as $address) {
            $this->assertSame($address, User::ownUrl($address));
        }
        $this->assertSame('https://localhost/machines', User::ownUrl('https://localhost/machines'));
        $this->assertSame('/a?x=$%7Balert(1)%7D%60%27', User::ownUrl("/a?x=\${alert(1)}`'"));
        $this->assertNull(User::ownUrl(null));
        $this->assertNull(User::ownUrl(['/machines']));
    }

    public function test_authenticate_is_not_found_when_not_demo()
    {
        Log::spy();

        $response = $this->post(route('login.authenticate'), [
            'email' => 'test@example.com',
        ]);

        $response->assertNotFound();
        Log::shouldNotHaveReceived('info');
    }

    public function test_logout()
    {
        $user = User::factory()->withRole(Role::CUSTOMER)->create([
            'email' => 'test@example.com',
        ]);

        $response = $this->actingAs($user)->get(route('logout'));
        $response->assertRedirect('/');
        $this->assertGuest();
    }

    public function test_signing_out_keeps_the_accounts_remembered_sign_ins_on_other_devices()
    {
        config(['auth.providers.users.model' => User::class]);
        $user = User::factory()->withRole(Role::CUSTOMER)->create(['remember_token' => str_repeat('a', 60)]);
        $guard = auth()->guard();
        $recaller = $user->getAuthIdentifier() . '|' . $user->getRememberToken() . '|' . $guard->hashPasswordForCookie($user->getAuthPassword());

        $response = $this->actingAs($user)->withCookie($guard->getRecallerName(), $recaller)->get(route('logout'));

        $this->assertGuest();
        $this->assertTrue($response->getCookie($guard->getRecallerName(), false)->isCleared());
        $this->assertSame(str_repeat('a', 60), $user->fresh()->getRememberToken());
    }

    public function test_signing_out_of_a_shared_demo_account_keeps_its_remembered_sign_ins_elsewhere()
    {
        config(['app.demo' => true, 'auth.providers.users.model' => User::class]);
        $user = User::factory()->withRole(Role::CUSTOMER)->create(['remember_token' => str_repeat('a', 60)]);
        $guard = auth()->guard();
        $recaller = $user->getAuthIdentifier() . '|' . $user->getRememberToken() . '|' . $guard->hashPasswordForCookie($user->getAuthPassword());

        $response = $this->actingAs($user)->withCookie($guard->getRecallerName(), $recaller)->get(route('logout'));

        $response->assertRedirect('/');
        $this->assertGuest();
        $this->assertTrue($response->getCookie($guard->getRecallerName(), false)->isCleared());
        $this->assertSame(str_repeat('a', 60), $user->fresh()->getRememberToken());
    }

    public function test_user_crud_routes()
    {
        $customer = User::factory()->withRole(Role::CUSTOMER)->create();
        $operator = User::factory()->withRole(Role::OPERATOR)->create();
        $manager = User::factory()->withRole(Role::MANAGER)->create();
        $admin = User::factory()->withRole(Role::ADMIN)->create();

        $this->actingAs($customer);
        $this->get(route('users.show', ['user' => $customer]))->assertStatus(200);
        $this->get(route('users.show', ['user' => $operator]))->assertStatus(403);
        $this->get(route('users.show', ['user' => $manager]))->assertStatus(403);
        $this->get(route('users.show', ['user' => $admin]))->assertStatus(403);
        $this->post(route('users.update', ['user' => $customer]), ['name' => 'Updated Name'])->assertStatus(302);
        $this->post(route('users.update', ['user' => $operator]), ['name' => 'Updated Name'])->assertStatus(403);
        $this->post(route('users.update', ['user' => $manager]), ['name' => 'Updated Name'])->assertStatus(403);
        $this->post(route('users.update', ['user' => $admin]), ['name' => 'Updated Name'])->assertStatus(403);
        $this->post(route('users.update', ['user' => $customer, 'role' => Role::OPERATOR]))->assertStatus(403);

        $this->actingAs($operator);
        $this->get(route('users.show', ['user' => $customer]))->assertStatus(403);
        $this->get(route('users.show', ['user' => $operator]))->assertStatus(200);
        $this->get(route('users.show', ['user' => $manager]))->assertStatus(403);
        $this->get(route('users.show', ['user' => $admin]))->assertStatus(403);
        $this->post(route('users.update', ['user' => $customer]), ['name' => 'Updated Name'])->assertStatus(403);
        $this->post(route('users.update', ['user' => $operator]), ['name' => 'Updated Name'])->assertStatus(302);
        $this->post(route('users.update', ['user' => $manager]), ['name' => 'Updated Name'])->assertStatus(403);
        $this->post(route('users.update', ['user' => $admin]), ['name' => 'Updated Name'])->assertStatus(403);
        $this->post(route('users.update', ['user' => $customer, 'role' => Role::OPERATOR]))->assertStatus(403);
        $this->post(route('users.update', ['user' => $customer, 'role' => Role::MANAGER]))->assertStatus(403);
        $this->post(route('users.update', ['user' => $customer, 'role' => Role::ADMIN]))->assertStatus(403);

        $this->actingAs($manager);
        $this->get(route('users.show', ['user' => $customer]))->assertStatus(200);
        $this->get(route('users.show', ['user' => $operator]))->assertStatus(200);
        $this->get(route('users.show', ['user' => $manager]))->assertStatus(200);
        $this->get(route('users.show', ['user' => $admin]))->assertStatus(403);
        $this->post(route('users.update', ['user' => $customer]), ['name' => 'Updated Name'])->assertStatus(302);
        $this->post(route('users.update', ['user' => $operator]), ['name' => 'Updated Name'])->assertStatus(302);
        $this->post(route('users.update', ['user' => $manager]), ['name' => 'Updated Name'])->assertStatus(302);
        $this->post(route('users.update', ['user' => $admin]), ['name' => 'Updated Name'])->assertStatus(403);
        $this->post(route('users.update', ['user' => $customer, 'role' => Role::OPERATOR]))->assertStatus(302);
        $this->post(route('users.update', ['user' => $customer, 'role' => Role::MANAGER]))->assertStatus(302);
        $this->post(route('users.update', ['user' => $customer, 'role' => Role::ADMIN]))->assertStatus(403);
        $this->post(route('users.update', ['user' => $operator, 'role' => Role::CUSTOMER]))->assertStatus(302);

        $this->actingAs($admin);
        $this->get(route('users.show', ['user' => $customer]))->assertStatus(200);
        $this->get(route('users.show', ['user' => $operator]))->assertStatus(200);
        $this->get(route('users.show', ['user' => $manager]))->assertStatus(200);
        $this->get(route('users.show', ['user' => $admin]))->assertStatus(200);
        $this->post(route('users.update', ['user' => $customer]), ['name' => 'Updated Name'])->assertStatus(302);
        $this->post(route('users.update', ['user' => $operator]), ['name' => 'Updated Name'])->assertStatus(302);
        $this->post(route('users.update', ['user' => $manager]), ['name' => 'Updated Name'])->assertStatus(302);
        $this->post(route('users.update', ['user' => $admin]), ['name' => 'Updated Name'])->assertStatus(302);
        $this->post(route('users.update', ['user' => $customer, 'role' => Role::OPERATOR]))->assertStatus(302);
        $this->post(route('users.update', ['user' => $customer, 'role' => Role::MANAGER]))->assertStatus(302);
        $this->post(route('users.update', ['user' => $customer, 'role' => Role::ADMIN]))->assertStatus(302);
        $this->post(route('users.update', ['user' => $operator, 'role' => Role::CUSTOMER]))->assertStatus(302);
    }
}
