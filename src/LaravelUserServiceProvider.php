<?php

namespace InternetGuru\LaravelUser;

use Exception;
use Illuminate\Auth\AuthManager;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Contracts\Http\Kernel as HttpKernelContract;
use Illuminate\Foundation\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use InternetGuru\LaravelCommon\Support\PrivacyPolicy;
use InternetGuru\LaravelCommon\Support\Throttle;
use InternetGuru\LaravelUser\Auth\LegacyIdUserProvider;
use InternetGuru\LaravelUser\Http\Middleware\EndRevokedSignIn;
use InternetGuru\LaravelUser\Http\Middleware\KeepRememberedSignIn;
use InternetGuru\LaravelUser\Models\User;
use InternetGuru\LaravelUser\Models\UserDevice;
use InternetGuru\LaravelUser\Models\UserInstanceInvitation;
use InternetGuru\LaravelUser\Models\UserInstanceRequest;
use InternetGuru\LaravelUser\Models\UserInstanceRole;
use InternetGuru\LaravelUser\Policies\UserInstancePolicy;
use InternetGuru\LaravelUser\Policies\UserPolicy;
use InternetGuru\LaravelUser\SocialiteProviders\SeznamProvider;
use InternetGuru\LaravelUser\Support\Application;
use InternetGuru\LaravelUser\Support\DeviceSignIns;
use InternetGuru\LaravelUser\Support\InstanceContext;
use InternetGuru\LaravelUser\Support\Instances;
use InvalidArgumentException;

class LaravelUserServiceProvider extends ServiceProvider
{
    public function register()
    {
        // Scoped, so what a request learned about instances never reaches the next one under Octane
        $this->app->scoped(InstanceContext::class);

        // Replaces the built-in eloquent driver, so applications keep their auth config
        $this->callAfterResolving('auth', function (AuthManager $auth) {
            $auth->provider('eloquent', function ($app, array $config) {
                $provider = is_a($config['model'], User::class, true) ? LegacyIdUserProvider::class : EloquentUserProvider::class;

                return new $provider($app['hash'], $config['model']);
            });
        });
    }

    /**
     * @return void
     */
    public function boot()
    {
        // test session.expire_on_close is set to true and lifetime is set to 2 hours
        if (config('session.expire_on_close') !== true || config('session.lifetime') != 120) {
            $message = 'Set session.expire_on_close to true and session.lifetime to 120 (2 hours) in your config/session.php file.';
            if (app()->hasDebugModeEnabled()) {
                throw new Exception($message);
            }

            Log::warning($message);
        }

        // load views, routes, translations, config
        $this->mergeConfigFrom(__DIR__ . '/../config/services.php', 'services');
        $this->mergeConfigFrom(__DIR__ . '/../config/ig-user.php', 'ig-user');
        $this->registerPinBudgets();
        $this->registerPinVerifyLimiter();
        $this->loadViewsFrom(__DIR__ . '/../resources/views', 'ig-user');
        Route::middleware('web')->group(__DIR__ . '/../routes/web.php');
        $this->loadTranslationsFrom(__DIR__ . '/../lang', 'ig-user');

        // The account and sign-in section of the shared privacy page
        PrivacyPolicy::register('account', 'ig-user::privacy.oauth', 30);

        // register UserPolicy
        Gate::policy(User::class, UserPolicy::class);

        Blade::componentNamespace('InternetGuru\\LaravelUser\\View\\Components', 'ig-user');

        // Invitations to the whole application, and their links, are always there
        Route::middleware('web')->group(__DIR__ . '/../routes/application.php');
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('model:prune', ['--model' => [UserDevice::class, UserInstanceInvitation::class, UserInstanceRequest::class]])->daily();
        });

        if (array_key_exists(Application::TYPE, Instances::models())) {
            throw new InvalidArgumentException(sprintf('The instance alias "%s" is reserved for the whole application.', Application::TYPE));
        }

        // Instance roles are opt-in: without the flag an application gets no instance routes or policy
        if (Instances::enabled()) {
            Route::middleware('web')->group(__DIR__ . '/../routes/instances.php');
            Gate::policy(UserInstanceRole::class, UserInstancePolicy::class);
        }

        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');

        // publish config, lang, views, policies
        $this->publishes([
            __DIR__ . '/../lang' => base_path('lang/vendor/ig-user'),
        ], 'ig-user:translations');
        $this->publishes([
            __DIR__ . '/../resources/views' => resource_path('views/vendor/ig-user'),
        ], 'ig-user:views');
        $this->publishes([
            __DIR__ . '/Policies' => app_path('Policies'),
        ], 'ig-user:policies');

        $this->registerSanitizeTypes();
        $this->registerMiddleware();

        // extend socialite with seznam provider
        $socialite = $this->app->make('Laravel\Socialite\Contracts\Factory');
        $socialite->extend(
            'seznam',
            function ($app) use ($socialite) {
                $config = $app['config']['services.seznam'];

                return $socialite->buildProvider(SeznamProvider::class, $config);
            }
        );
    }

    /**
     * Declare the sanitization type of every field this package's forms submit.
     *
     * internetguru/laravel-common normalizes input by what a value is, and
     * reports anything it cannot type rather than guessing. The fields below
     * are the ones only this package knows about; `email`, `name`, `phone`,
     * `pin`, `role`, `q` and `merge_user_id` are already covered by its
     * defaults, and `prev_url` by the `*_url` pattern.
     *
     * Entries the application has already set win, so publishing a config and
     * changing one of these keeps working.
     */
    private function registerSanitizeTypes(): void
    {
        $config = $this->app->make('config');
        $types = $config->get('ig-common.sanitize.types');

        if (! is_array($types)) {
            return;
        }

        $config->set('ig-common.sanitize.types', [
            // Submit buttons and checkboxes, posted as strings by the browser.
            'register' => 'flag',
            'register_check' => 'flag',
            'resend' => 'flag',
            // Role selects of the members screens, named apart so one form's old input never fills another's
            'request_role' => 'code',
            ...(Instances::enabled() ? ['member_role' => 'code'] : []),
            ...$types,
        ]);
    }

    // An application may declare a budget itself to change more than its limit; what it leaves out keeps these defaults
    private function registerPinBudgets(): void
    {
        // The floors keep safe mode from locking out a shared office, or everyone once the shared budget is spent
        $budgets = [
            'pin-login-email' => ['limit' => config('ig-user.pin_email_limit'), 'floor' => 10, 'per' => 3600, 'mode' => 'enforce'],
            'pin-login-lookup' => ['limit' => config('ig-user.pin_lookup_limit'), 'floor' => 10, 'per' => 3600, 'mode' => 'enforce'],
            // Shared, as guesses spread over many accounts and addresses pass the other limits
            'pin-login-failed' => ['limit' => config('ig-user.pin_failed_limit'), 'per' => 3600, 'scope' => 'shared', 'mode' => 'enforce'],
            // Shared, as a wave of emails from many addresses to many mailboxes passes the other limits
            'pin-login-sent' => ['limit' => config('ig-user.pin_sent_limit'), 'floor' => 30, 'per' => 3600, 'scope' => 'shared', 'mode' => 'enforce'],
            'pin-login-sent-new' => ['limit' => config('ig-user.pin_sent_new_limit'), 'per' => 3600, 'scope' => 'shared', 'mode' => 'enforce'],
        ];

        foreach ($budgets as $budget => $defaults) {
            config(["ig-common.throttle.budgets.$budget" => [...$defaults, ...(array) config("ig-common.throttle.budgets.$budget", [])]]);
        }
    }

    // Laravel's own throttle:5,10 counts single addresses, which a guest on IPv6 can change at will
    private function registerPinVerifyLimiter(): void
    {
        RateLimiter::for('pin-login-verify', fn (Request $request): Limit => Limit::perMinutes(10, 5)->by(Throttle::guestAddress($request)));
    }

    private function registerMiddleware(): void
    {
        // Through the kernel: it overwrites the router's groups whenever it is resolved after boot, as in tests.
        $this->callAfterResolving(HttpKernelContract::class, function (HttpKernel $kernel) {
            $kernel->appendMiddlewareToGroup('web', EndRevokedSignIn::class);
            $kernel->appendMiddlewareToGroup('web', KeepRememberedSignIn::class);
            // Otherwise a route's auth check would let an ended session through
            $kernel->addToMiddlewarePriorityBefore(AuthenticatesRequests::class, EndRevokedSignIn::class);
        });

        Event::listen(Login::class, fn (Login $event) => $this->app->make(DeviceSignIns::class)->signedIn($event));
    }
}
