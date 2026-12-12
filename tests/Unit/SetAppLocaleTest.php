<?php

namespace Tests\Unit;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Session;
use InternetGuru\LaravelUser\Http\Middleware\SetAppLocale;
use Tests\TestCase;

class SetAppLocaleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Config::set('languages', ['en' => 'English', 'es' => 'Spanish']);
    }

    public function test_handle_with_valid_lang_parameter()
    {
        $middleware = new SetAppLocale;
        $request = Request::create('/some-path?lang=es', 'GET');
        $next = function ($request) {
            return $request;
        };

        $response = $middleware->handle($request, $next);

        $this->assertEquals('es', App::getLocale());
        $this->assertEquals('es', Session::get('locale'));
        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertEquals('/some-path', parse_url($response->getTargetUrl(), PHP_URL_PATH));
    }

    public function test_handle_with_invalid_lang_parameter()
    {
        $middleware = new SetAppLocale;
        $request = Request::create('/some-path?lang=fr', 'GET');
        $next = function ($request) {
            return $request;
        };

        $middleware->handle($request, $next);

        $this->assertEquals(config('app.locale'), App::getLocale());
        $this->assertEquals(config('app.locale'), Session::get('locale'));
    }

    public function test_handle_uses_authenticated_user_language()
    {
        $user = User::factory()->create(['lang' => 'es']);
        Auth::login($user);

        $middleware = new SetAppLocale;
        $request = Request::create('/some-path', 'GET');
        $next = function ($request) {
            return $request;
        };

        $middleware->handle($request, $next);

        $this->assertEquals('es', App::getLocale());
    }

    public function test_handle_uses_session_locale()
    {
        Session::put('locale', 'es');

        $middleware = new SetAppLocale;
        $request = Request::create('/some-path', 'GET');
        $next = function ($request) {
            return $request;
        };

        $middleware->handle($request, $next);

        $this->assertEquals('es', App::getLocale());
    }

    public function test_handle_detects_language_from_request()
    {
        $middleware = new SetAppLocale;
        $request = Request::create('/some-path', 'GET');
        $request->headers->set('Accept-Language', 'es,en;q=0.8');
        $next = function ($request) {
            return $request;
        };

        $middleware->handle($request, $next);

        $this->assertEquals('es', App::getLocale());
        $this->assertEquals('es', Session::get('locale'));
    }

    public function test_handle_defaults_to_app_locale()
    {
        $middleware = new SetAppLocale;
        $request = Request::create('/some-path', 'GET');
        $next = function ($request) {
            return $request;
        };

        $middleware->handle($request, $next);

        $this->assertEquals(config('app.locale'), App::getLocale());
        $this->assertEquals(config('app.locale'), Session::get('locale'));
    }

    public function test_set_lang_updates_user_language()
    {
        $user = User::factory()->create(['lang' => 'en']);
        Auth::login($user);

        $middleware = new SetAppLocale;
        $middleware->setLang('es');

        $user->refresh();
        $this->assertEquals('es', $user->lang);
        $this->assertEquals('es', App::getLocale());
        $this->assertEquals('es', Session::get('locale'));
    }

    public function test_detect_lang_returns_supported_language()
    {
        $middleware = new SetAppLocale;
        $request = Request::create('/some-path', 'GET');
        $request->headers->set('Accept-Language', 'es,en;q=0.8');

        $lang = $middleware->detectLang($request);

        $this->assertEquals('es', $lang);
    }

    public function test_detect_lang_returns_default_when_no_supported_language()
    {
        Config::set('app.locale', 'en');
        $middleware = new SetAppLocale;
        $request = Request::create('/some-path', 'GET');
        $request->headers->set('Accept-Language', 'fr,de;q=0.8');

        $lang = $middleware->detectLang($request);

        $this->assertEquals('en', $lang);
    }

    public function test_handle_browser_detection_redirects_to_lang_domain()
    {
        Config::set('ig-user.lang_domains', ['cs' => 'qrpoukazy.cz']);
        Config::set('app.locale', 'en');
        Config::set('languages', ['cs' => 'Česky', 'en' => 'English', 'da' => 'Dansk']);

        $middleware = new SetAppLocale;
        $request = Request::create('http://www.giftcarder.io/some-path', 'GET');
        $request->headers->set('Accept-Language', 'cs,cs-CZ;q=0.9');
        $next = function ($request) {
            return $request;
        };

        $response = $middleware->handle($request, $next);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertStringContainsString('qrpoukazy.cz', $response->getTargetUrl());
        $this->assertStringContainsString('lang=cs', $response->getTargetUrl());
    }

    public function test_handle_browser_detection_serves_unmapped_language_on_main_domain()
    {
        Config::set('ig-user.lang_domains', ['cs' => 'qrpoukazy.cz']);
        Config::set('app.locale', 'en');
        Config::set('languages', ['cs' => 'Česky', 'en' => 'English', 'da' => 'Dansk']);

        $middleware = new SetAppLocale;
        $request = Request::create('http://www.giftcarder.io/some-path', 'GET');
        $request->headers->set('Accept-Language', 'da,da-DK;q=0.9');
        $next = function ($request) {
            return $request;
        };

        $middleware->handle($request, $next);

        $this->assertEquals('da', App::getLocale());
        $this->assertEquals('da', Session::get('locale'));
    }

    public function test_handle_enforces_lang_domain_language()
    {
        Config::set('ig-user.lang_domains', ['en' => 'giftcarder.io']);
        Config::set('languages', ['cs' => 'Česky', 'en' => 'English']);

        $middleware = new SetAppLocale;
        $request = Request::create('http://giftcarder.io/some-path', 'GET');
        $next = function ($request) {
            return $request;
        };

        $middleware->handle($request, $next);

        $this->assertEquals('en', App::getLocale());
        $this->assertEquals('en', Session::get('locale'));
    }

    public function test_handle_redirects_lang_param_to_lang_domain()
    {
        Config::set('ig-user.lang_domains', ['en' => 'giftcarder.io']);
        Config::set('languages', ['cs' => 'Česky', 'en' => 'English']);

        $middleware = new SetAppLocale;
        $request = Request::create('http://qrpoukazy.cz/some-path?lang=en', 'GET', ['lang' => 'en']);
        $next = function ($request) {
            return $request;
        };

        $response = $middleware->handle($request, $next);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertStringContainsString('giftcarder.io', $response->getTargetUrl());
        $this->assertStringContainsString('lang=en', $response->getTargetUrl());
    }

    public function test_handle_lang_param_on_lang_domain_redirects_to_main_domain()
    {
        Config::set('ig-user.lang_domains', ['en' => 'giftcarder.io']);
        Config::set('app.www', 'qrpoukazy.cz');
        Config::set('languages', ['cs' => 'Česky', 'en' => 'English']);

        $middleware = new SetAppLocale;
        $request = Request::create('http://giftcarder.io/some-path?lang=cs', 'GET', ['lang' => 'cs']);
        $next = function ($request) {
            return $request;
        };

        $response = $middleware->handle($request, $next);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertStringContainsString('qrpoukazy.cz', $response->getTargetUrl());
        $this->assertStringContainsString('lang=cs', $response->getTargetUrl());
    }

    public function test_handle_lang_param_to_lang_domain_overrides_stale_session()
    {
        Config::set('ig-user.lang_domains', ['cs' => 'qrpoukazy.cz']);
        Config::set('app.www', 'www.giftcarder.io');
        Config::set('languages', ['cs' => 'Česky', 'da' => 'Dansk', 'en' => 'English']);

        // Simulate: user was on qrpoukazy.cz before with da, then clicks ?lang=cs from www.giftcarder.io
        $middleware = new SetAppLocale;
        $request = Request::create('http://www.giftcarder.io/some-path?lang=cs', 'GET', ['lang' => 'cs']);
        $next = function ($request) {
            return $request;
        };

        $response = $middleware->handle($request, $next);

        // Must redirect to qrpoukazy.cz WITH ?lang=cs so the stale session there is overridden
        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertStringContainsString('qrpoukazy.cz', $response->getTargetUrl());
        $this->assertStringContainsString('lang=cs', $response->getTargetUrl());
    }

    public function test_handle_session_locale_redirects_to_lang_domain()
    {
        Config::set('ig-user.lang_domains', ['en' => 'giftcarder.io']);
        Config::set('languages', ['cs' => 'Česky', 'en' => 'English']);
        Session::put('locale', 'en');

        $middleware = new SetAppLocale;
        $request = Request::create('http://qrpoukazy.cz/some-path', 'GET');
        $next = function ($request) {
            return $request;
        };

        $response = $middleware->handle($request, $next);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertStringContainsString('giftcarder.io', $response->getTargetUrl());
    }

    public function test_handle_on_lang_domain_redirects_mismatched_session_locale()
    {
        Config::set('ig-user.lang_domains', ['en' => 'giftcarder.io']);
        Config::set('app.www', 'qrpoukazy.cz');
        Config::set('languages', ['cs' => 'Česky', 'en' => 'English']);
        Session::put('locale', 'cs');

        $middleware = new SetAppLocale;
        $request = Request::create('http://giftcarder.io/some-path', 'GET');
        $next = function ($request) {
            return $request;
        };

        $response = $middleware->handle($request, $next);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertStringContainsString('qrpoukazy.cz', $response->getTargetUrl());
    }

    public function test_handle_reads_lang_domains_from_laravel_common_when_its_own_are_unset()
    {
        Config::set('ig-user.lang_domains', null);
        Config::set('ig-common.lang_domains', ['en' => 'giftcarder.io']);
        Config::set('languages', ['cs' => 'Česky', 'en' => 'English']);

        $middleware = new SetAppLocale;
        $request = Request::create('http://giftcarder.io/some-path', 'GET');

        $middleware->handle($request, fn ($request) => $request);

        $this->assertEquals('en', App::getLocale());
    }

    public function test_a_language_restored_from_the_user_is_not_saved_again()
    {
        $user = User::factory()->create(['lang' => 'es']);
        Auth::login($user);
        $saves = 0;
        User::saved(function () use (&$saves) {
            $saves++;
        });

        $middleware = new SetAppLocale;
        $middleware->handle(Request::create('/some-path', 'GET'), fn ($request) => $request);

        $this->assertEquals('es', App::getLocale());
        $this->assertSame(0, $saves);
    }

    public function test_a_language_chosen_by_a_signed_in_user_is_saved()
    {
        $user = User::factory()->create(['lang' => 'en']);
        Auth::login($user);

        (new SetAppLocale)->handle(Request::create('/some-path?lang=es', 'GET'), fn ($request) => $request);

        $this->assertEquals('es', $user->fresh()->lang);
    }

    public function test_the_user_language_wins_over_the_session()
    {
        Auth::login(User::factory()->create(['lang' => 'es']));
        Session::put('locale', 'en');

        (new SetAppLocale)->handle(Request::create('/some-path', 'GET'), fn ($request) => $request);

        $this->assertEquals('es', App::getLocale());
    }

    public function test_an_unsupported_user_language_falls_back_to_the_session_without_a_save()
    {
        $user = User::factory()->create(['lang' => 'fr']);
        Auth::login($user);
        Session::put('locale', 'es');

        (new SetAppLocale)->handle(Request::create('/some-path', 'GET'), fn ($request) => $request);

        $this->assertEquals('es', App::getLocale());
        $this->assertEquals('fr', $user->fresh()->lang);
    }

    public function test_a_language_domain_saves_its_language_for_a_signed_in_user()
    {
        Config::set('ig-user.lang_domains', ['en' => 'giftcarder.io']);
        Config::set('languages', ['cs' => 'Česky', 'en' => 'English']);
        $user = User::factory()->create(['lang' => null]);
        Auth::login($user);

        (new SetAppLocale)->handle(Request::create('http://giftcarder.io/some-path', 'GET'), fn ($request) => $request);

        $this->assertEquals('en', $user->fresh()->lang);
    }

    public function test_a_guest_choosing_a_language_saves_no_user()
    {
        $user = User::factory()->create(['lang' => 'en']);

        (new SetAppLocale)->handle(Request::create('/some-path?lang=es', 'GET'), fn ($request) => $request);

        $this->assertEquals('es', Session::get('locale'));
        $this->assertEquals('en', $user->fresh()->lang);
    }
}
