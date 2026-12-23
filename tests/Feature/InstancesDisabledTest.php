<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use InternetGuru\LaravelUser\Enums\Role;
use InternetGuru\LaravelUser\Models\UserInstanceInvitation;
use InternetGuru\LaravelUser\Models\UserInstanceRole;
use InternetGuru\LaravelUser\Support\PermissionSummary;
use Tests\TestCase;

/**
 * An application that did not turn instance roles on is the application it was before them, apart from the link of an
 * invitation to the whole application.
 */
class InstancesDisabledTest extends TestCase
{
    public function test_no_instance_route_is_registered_but_the_invitation_link_of_the_application()
    {
        $names = array_keys(Route::getRoutes()->getRoutesByName());
        $instanceRoutes = array_filter($names, fn (string $name) => str_starts_with($name, 'instances.') && ! str_starts_with($name, 'instances.invitation.'));

        $this->assertSame([], array_values($instanceRoutes));
        $this->get('/instance-invitation')->assertNotFound();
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

    public function test_a_link_into_an_instance_opens_nothing_while_instances_are_off()
    {
        config(['ig-user.instance_models' => ['team' => User::class], 'app.demo' => false]);
        $manager = User::factory()->withRole(Role::MANAGER)->create();
        $token = str_repeat('t', UserInstanceInvitation::TOKEN_LENGTH);
        UserInstanceInvitation::create([
            'instance_type' => 'team', 'instance_id' => 1, 'email' => 'new@example.com', 'role' => Role::OPERATOR,
            'token_hash' => UserInstanceInvitation::hashToken($token), 'invited_by' => $manager->id, 'expires_at' => now()->addDay(),
        ]);
        $this->actingAs(User::factory()->withRole(Role::CUSTOMER)->create());

        $this->get(route('instances.invitation.show', ['token' => $token]));
        $this->get(route('instances.invitation.show'))->assertNotFound();
        $this->post(route('instances.invitation.accept'))->assertRedirect(route('instances.invitation.show'));

        $this->assertSame(0, UserInstanceRole::query()->count());
    }
}
