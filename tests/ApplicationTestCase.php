<?php

namespace Tests;

use App\Models\User;
use InternetGuru\LaravelCommon\Http\Middleware\PreventDuplicateSubmissions;
use InternetGuru\LaravelUser\Enums\Role;
use InternetGuru\LaravelUser\Support\ApplicationMemberships;

/** Turns requests for a role in the application on before the provider boots, as an application's configuration does. */
abstract class ApplicationTestCase extends TestCase
{
    protected function getEnvironmentSetUp($app)
    {
        parent::getEnvironmentSetUp($app);
        $app['config']->set('ig-user.role_requests', true);
        $app['config']->set('app.name', 'Corner Bistro');
    }

    protected function setUp(): void
    {
        parent::setUp();
        // The same form is posted repeatedly within one test, which the middleware takes for a double click
        $this->withoutMiddleware(PreventDuplicateSubmissions::class);
        config(['app.demo' => false]);
    }

    protected function memberships(): ApplicationMemberships
    {
        return app(ApplicationMemberships::class);
    }

    protected function user(Role $role): User
    {
        return User::factory()->withRole($role)->create();
    }

    protected function token(string $url): string
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        return $query['token'];
    }
}
