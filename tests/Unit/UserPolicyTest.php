<?php

namespace Tests\Unit\Policies;

use App\Models\User;
use InternetGuru\LaravelUser\Enums\Role;
use InternetGuru\LaravelUser\Policies\UserPolicy;
use Tests\TestCase;

class UserPolicyTest extends TestCase
{
    protected UserPolicy $policy;

    protected function setUp(): void
    {
        parent::setUp();
        $this->policy = new UserPolicy;
    }

    public function test_view_is_granted_to_who_can_edit()
    {
        $manager = User::factory()->create(['role' => Role::MANAGER]);
        $operator = User::factory()->create(['role' => Role::OPERATOR]);
        $customer = User::factory()->create(['role' => Role::CUSTOMER]);

        $this->assertTrue($this->policy->view($manager, $customer));
        $this->assertTrue($this->policy->view($customer, $customer));
        $this->assertFalse($this->policy->view($operator, $customer));
    }

    public function test_crud()
    {
        $admin = User::factory()->create(['role' => Role::ADMIN]);
        $manager = User::factory()->create(['role' => Role::MANAGER]);
        $operator = User::factory()->create(['role' => Role::OPERATOR]);
        $customer = User::factory()->create(['role' => Role::CUSTOMER]);

        // Admin can CRUD any user
        $this->assertTrue($this->policy->crud($admin, $admin));
        $this->assertTrue($this->policy->crud($admin, $manager));
        $this->assertTrue($this->policy->crud($admin, $operator));
        $this->assertTrue($this->policy->crud($admin, $customer));

        // Manager can CRUD self and users with roles lower than or equal to MANAGER
        $this->assertTrue($this->policy->crud($manager, $manager));
        $this->assertTrue($this->policy->crud($manager, $operator));
        $this->assertTrue($this->policy->crud($manager, $customer));
        $this->assertFalse($this->policy->crud($manager, $admin));

        // Operator can only CRUD self
        $this->assertTrue($this->policy->crud($operator, $operator));
        $this->assertFalse($this->policy->crud($operator, $manager));
        $this->assertFalse($this->policy->crud($operator, $customer));
        $this->assertFalse($this->policy->crud($operator, $admin));

        // Customer can only CRUD self
        $this->assertTrue($this->policy->crud($customer, $customer));
        $this->assertFalse($this->policy->crud($customer, $operator));
        $this->assertFalse($this->policy->crud($customer, $manager));
        $this->assertFalse($this->policy->crud($customer, $admin));
    }

    public function test_view_any()
    {
        $admin = User::factory()->create(['role' => Role::ADMIN]);
        $manager = User::factory()->create(['role' => Role::MANAGER]);
        $operator = User::factory()->create(['role' => Role::OPERATOR]);
        $customer = User::factory()->create(['role' => Role::CUSTOMER]);

        $this->assertTrue($this->policy->viewAny($admin));
        $this->assertTrue($this->policy->viewAny($manager));
        $this->assertFalse($this->policy->viewAny($operator));
        $this->assertFalse($this->policy->viewAny($customer));
    }

    public function test_administrate()
    {
        $admin = User::factory()->create(['role' => Role::ADMIN]);
        $manager = User::factory()->create(['role' => Role::MANAGER]);
        $operator = User::factory()->create(['role' => Role::OPERATOR]);

        $this->assertTrue($this->policy->administrate($admin, $manager));
        $this->assertTrue($this->policy->administrate($manager, $operator));
        $this->assertFalse($this->policy->administrate($operator, $manager));
    }

    public function test_set_role()
    {
        $admin = User::factory()->create(['role' => Role::ADMIN]);
        $manager = User::factory()->create(['role' => Role::MANAGER]);
        $operator = User::factory()->create(['role' => Role::OPERATOR]);
        $customer = User::factory()->create(['role' => Role::CUSTOMER]);

        // Admin can set any role
        $this->assertTrue($this->policy->setRole($admin, $operator, Role::ADMIN->level()));
        $this->assertTrue($this->policy->setRole($admin, $operator, Role::MANAGER->level()));
        $this->assertTrue($this->policy->setRole($admin, $operator, Role::CUSTOMER->level()));

        // Manager can set roles up to MANAGER level
        $this->assertTrue($this->policy->setRole($manager, $operator, Role::OPERATOR->level()));
        $this->assertTrue($this->policy->setRole($manager, $operator, Role::CUSTOMER->level()));
        $this->assertTrue($this->policy->setRole($manager, $operator, Role::MANAGER->level()));
        $this->assertFalse($this->policy->setRole($manager, $operator, Role::ADMIN->level()));

        // Manager can change another manager, but no account above their level
        $this->assertTrue($this->policy->setRole($manager, User::factory()->create(['role' => Role::MANAGER]), Role::OPERATOR->level()));
        foreach (Role::cases() as $role) {
            $this->assertFalse($this->policy->setRole($manager, $admin, $role->level()));
        }

        // Operator cannot set roles
        $this->assertFalse($this->policy->setRole($operator, $customer, Role::OPERATOR->level()));
    }

    public function test_merge_is_disabled_by_default()
    {
        $admin = User::factory()->create(['role' => Role::ADMIN]);
        $customer = User::factory()->create(['role' => Role::CUSTOMER]);

        $this->assertFalse($this->policy->merge($admin, $admin, $customer));
    }

    public function test_merge()
    {
        config(['ig-user.merge' => true]);

        $admin = User::factory()->create(['role' => Role::ADMIN]);
        $manager = User::factory()->create(['role' => Role::MANAGER]);
        $otherManager = User::factory()->create(['role' => Role::MANAGER]);
        $operator = User::factory()->create(['role' => Role::OPERATOR]);
        $customer = User::factory()->create(['role' => Role::CUSTOMER]);

        // Admin can merge any pair
        $this->assertTrue($this->policy->merge($admin, $operator, $customer));
        $this->assertTrue($this->policy->merge($admin, $manager, $admin));

        // Manager can merge accounts at or below their own level
        $this->assertTrue($this->policy->merge($manager, $operator, $customer));
        $this->assertTrue($this->policy->merge($manager, $manager, $customer));

        // A manager must not pull an admin into any group: group membership drives row
        // ownership, so that would grant access to the admin's records
        $this->assertFalse($this->policy->merge($manager, $manager, $admin));
        $this->assertFalse($this->policy->merge($manager, $admin, $customer));

        // A peer manager is allowed, consistently with crud: managers may already administer
        // each other, so this is a lateral move rather than an escalation
        $this->assertTrue($this->policy->merge($manager, $otherManager, $customer));

        // Below manager level nobody can merge, not even their own account
        $this->assertFalse($this->policy->merge($operator, $operator, $customer));
        $this->assertFalse($this->policy->merge($customer, $customer, $operator));
    }
}
