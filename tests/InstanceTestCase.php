<?php

namespace Tests;

use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use InternetGuru\LaravelCommon\Http\Middleware\PreventDuplicateSubmissions;
use InternetGuru\LaravelUser\Enums\Role;
use InternetGuru\LaravelUser\Models\UserInstanceRole;
use InternetGuru\LaravelUser\Support\InstanceMemberships;

/**
 * Tests of roles held in an instance, with the feature turned on before the provider boots, as an
 * application turns it on in its configuration.
 */
abstract class InstanceTestCase extends TestCase
{
    protected function getEnvironmentSetUp($app)
    {
        parent::getEnvironmentSetUp($app);
        $app['config']->set('ig-user.instances', true);
        $app['config']->set('ig-user.instance_models', ['team' => Team::class]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('teams', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });
        // The same form is posted repeatedly within one test, which the middleware takes for a double click
        $this->withoutMiddleware(PreventDuplicateSubmissions::class);
    }

    protected function memberships(): InstanceMemberships
    {
        return app(InstanceMemberships::class);
    }

    protected function team(string $name = 'Corner Bistro'): Team
    {
        return Team::create(['name' => $name]);
    }

    /**
     * An account with the lowest role in the application and the given role in the team.
     */
    protected function member(Team $team, Role $role): User
    {
        $user = User::factory()->withRole(Role::CUSTOMER)->create();
        $this->memberships()->add($team, $user, $role);

        return $user;
    }

    protected function customer(): User
    {
        return User::factory()->withRole(Role::CUSTOMER)->create();
    }

    protected function membership(Team $team, User $user): ?UserInstanceRole
    {
        return UserInstanceRole::query()->forInstance($team)->where('user_id', $user->id)->first();
    }
}
