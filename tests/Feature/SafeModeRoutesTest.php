<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use InternetGuru\LaravelUser\Enums\Role;
use InternetGuru\LaravelUser\Http\Middleware\PauseInSafeMode;
use InternetGuru\LaravelUser\Support\Instances;
use Tests\InstanceTestCase;

class SafeModeRoutesTest extends InstanceTestCase
{
    protected function getEnvironmentSetUp($app)
    {
        parent::getEnvironmentSetUp($app);
        $app['config']->set('ig-user.role_requests', true);
    }

    public function test_exactly_the_routes_that_change_accounts_are_paused()
    {
        $paused = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => in_array(PauseInSafeMode::class, $route->gatherMiddleware(), true))
            ->map(fn ($route) => $route->getName())
            ->sort()->values()->all();

        $this->assertSame([
            'instances.invitation.accept',
            'instances.invitations.store',
            'instances.members.update',
            'instances.requests.approve',
            'instances.requests.store',
            'users.invitations.store',
            'users.merge',
            'users.requests.approve',
            'users.requests.store',
            'users.unmerge',
            'users.update',
        ], $paused);
    }

    public function test_a_member_keeps_the_role_but_can_be_removed()
    {
        Notification::fake();
        $team = $this->team();
        $manager = $this->member($team, Role::MANAGER);
        $member = $this->member($team, Role::OPERATOR);
        $membership = ['membership' => $this->membership($team, $member)->id];
        config(['ig-common.safe.enabled' => true]);

        $this->actingAs($manager)->post(Instances::route('members.update', $team, $membership), ['member_role' => Role::MANAGER->value]);
        $this->assertSame(Role::OPERATOR, $this->membership($team, $member)->role);

        $this->actingAs($manager)->post(Instances::route('members.remove', $team, $membership));
        $this->assertNull($this->membership($team, $member));
    }
}
