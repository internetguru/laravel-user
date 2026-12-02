<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use InternetGuru\LaravelUser\Enums\Role;
use InternetGuru\LaravelUser\Models\UserInstanceRole;
use InternetGuru\LaravelUser\Support\PermissionSummary;
use Tests\TestCase;

/**
 * An application that did not turn instance roles on is the application it was before them.
 */
class InstancesDisabledTest extends TestCase
{
    public function test_no_route_is_registered()
    {
        $names = array_keys(Route::getRoutes()->getRoutesByName());

        $this->assertSame([], array_values(array_filter($names, fn (string $name) => str_starts_with($name, 'instances.'))));
        $this->get('/instance-invitation?token=' . str_repeat('a', 48))->assertNotFound();
    }

    public function test_no_policy_is_registered_and_the_role_list_is_unchanged()
    {
        $this->assertNull(Gate::getPolicyFor(UserInstanceRole::class));

        $summary = app(PermissionSummary::class);
        $this->assertSame([], $summary->groupedByInstanceRole());
        foreach ($summary->matrix() as $permissions) {
            $this->assertSame([], array_filter(array_keys($permissions), fn (string $key) => str_starts_with($key, 'UserInstancePolicy@')));
        }

        $this->actingAs(User::factory()->withRole(Role::CUSTOMER)->create())->get(route('role-list'))
            ->assertOk()
            ->assertDontSee(__('ig-user::role-list.instance-roles.title'));
    }

    public function test_the_join_form_shows_nothing()
    {
        $this->actingAs(User::factory()->create());

        $this->assertSame('', trim(Blade::render('<x-ig-user::instance-request action="/join" />')));
    }

    public function test_the_tables_are_prefixed_and_migrated_all_the_same()
    {
        foreach (['user_instance_roles', 'user_instance_invitations', 'user_instance_requests'] as $table) {
            $this->assertTrue(Schema::hasTable($table));
        }
    }
}
