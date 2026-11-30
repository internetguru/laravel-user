<?php

namespace Tests\Feature;

use App\Models\Team;
use App\Models\User;
use BackedEnum;
use Illuminate\Support\Facades\DB;
use InternetGuru\LaravelUser\Enums\Role;
use InternetGuru\LaravelUser\Models\User as BaseUser;
use InternetGuru\LaravelUser\Support\PermissionSummary;
use InternetGuru\LaravelUser\Support\PolicyArgumentResolver;
use ReflectionMethod;
use Tests\InstanceTestCase;

class InstanceRoleListTest extends InstanceTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['ig-user.role_list.policy_paths' => [
            __DIR__ . '/../src/App/Policies' => 'App\\Policies',
        ]]);
    }

    private function summary(): PermissionSummary
    {
        return app(PermissionSummary::class);
    }

    public function test_each_instance_role_lists_what_it_gains_over_the_role_below_it()
    {
        $grouped = $this->summary()->groupedByInstanceRole();

        $this->assertSame(['operator', 'supervisor', 'manager'], array_keys($grouped));
        $this->assertSame(['TeamPolicy@serve'], array_keys($grouped['operator']['granted']));
        $this->assertSame([], $grouped['supervisor']['granted']);
        $this->assertEqualsCanonicalizing(
            ['TeamPolicy@close', 'UserInstancePolicy@invite', 'UserInstancePolicy@manageMembers'],
            array_keys($grouped['manager']['granted'])
        );
    }

    public function test_abilities_of_the_whole_application_stay_out_of_the_instance_roles()
    {
        foreach ($this->summary()->groupedByInstanceRole() as $role) {
            foreach (array_keys($role['granted'] + $role['revoked']) as $key) {
                $this->assertStringNotContainsString('WidgetPolicy', $key);
                $this->assertStringNotContainsString('AccountPolicy', $key);
                $this->assertNotSame('UserInstancePolicy@requestToJoin', $key);
            }
        }
    }

    public function test_the_roles_of_the_whole_application_gain_nothing_in_an_instance()
    {
        $matrix = $this->summary()->matrix();

        foreach ($matrix as $permissions) {
            $this->assertArrayNotHasKey('TeamPolicy@serve', $permissions);
            $this->assertArrayNotHasKey('UserInstancePolicy@manageMembers', $permissions);
        }
    }

    public function test_the_sample_member_is_never_stored_nor_looked_up()
    {
        DB::enableQueryLog();
        $grouped = $this->summary()->groupedByInstanceRole();
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        [$user, $team] = $grouped['manager']['granted']['TeamPolicy@close']['arguments'];

        $this->assertSame([], $queries);
        $this->assertSame(0, User::count() + Team::count());
        $this->assertNull($user->getKey());
        $this->assertSame(Role::CUSTOMER, $user->role);
        $this->assertInstanceOf(Team::class, $team);
        $this->assertFalse($team->exists);
    }

    public function test_an_application_resolver_that_builds_its_own_accounts_still_gets_members()
    {
        $this->app->bind(PolicyArgumentResolver::class, fn () => new class extends PolicyArgumentResolver
        {
            protected function user(BackedEnum $role): BaseUser
            {
                $user = new User;
                $user->name = 'Sample of the application';
                $user->role = $role;

                return $user;
            }
        });

        $grouped = $this->summary()->groupedByInstanceRole();

        $this->assertSame(['TeamPolicy@serve'], array_keys($grouped['operator']['granted']));
        $this->assertSame('Sample of the application', $grouped['operator']['granted']['TeamPolicy@serve']['arguments'][0]->name);
    }

    public function test_a_summary_that_overrides_the_evaluation_keeps_its_say()
    {
        $summary = new class(app(PolicyArgumentResolver::class)) extends PermissionSummary
        {
            public int $evaluated = 0;

            protected function evaluate(string $className, ReflectionMethod $method, ?BackedEnum $role): ?array
            {
                $this->evaluated++;

                return parent::evaluate($className, $method, $role);
            }
        };

        $grouped = $summary->groupedByInstanceRole();

        $this->assertSame(['TeamPolicy@serve'], array_keys($grouped['operator']['granted']));
        $this->assertGreaterThan(0, $summary->evaluated);
        // The resolver of the whole application is back in place afterwards
        $this->assertArrayNotHasKey('TeamPolicy@serve', $summary->matrix()['operator']);
    }

    public function test_the_page_shows_the_instance_roles_under_their_own_names()
    {
        $this->app['translator']->addLines(['user.instance-roles.manager' => 'Owner'], 'en', 'ig-user');

        $this->actingAs($this->customer())->get(route('role-list'))
            ->assertOk()
            ->assertSee(__('ig-user::role-list.instance-roles.title'))
            ->assertSee('Owner')
            ->assertSee(__('ig-user::role-list.UserInstancePolicy@manageMembers'));
    }

    public function test_the_roles_of_the_whole_application_are_listed_only_for_its_administrators()
    {
        $this->actingAs($this->customer())->get(route('role-list'))
            ->assertOk()
            ->assertViewHas('props.rolePolicy', [])
            ->assertDontSee(Role::CUSTOMER->translation())
            ->assertDontSee(__('ig-user::role-list.UserPolicy@crud'))
            ->assertSee(__('ig-user::role-list.UserInstancePolicy@manageMembers'));

        $this->actingAs(User::factory()->withRole(Role::ADMIN)->create())->get(route('role-list'))
            ->assertOk()
            ->assertSee(Role::CUSTOMER->translation())
            ->assertSee(__('ig-user::role-list.instance-roles.title'));
    }
}
