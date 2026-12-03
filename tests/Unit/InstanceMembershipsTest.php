<?php

namespace Tests\Unit;

use App\Enums\TeamRole;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use InternetGuru\LaravelUser\Enums\Role;
use InternetGuru\LaravelUser\Events\InstanceMemberAdded;
use InternetGuru\LaravelUser\Events\InstanceMemberRemoved;
use InternetGuru\LaravelUser\Exceptions\InstanceMembershipException;
use InternetGuru\LaravelUser\Models\UserInstanceInvitation;
use InternetGuru\LaravelUser\Models\UserInstanceRequest;
use InternetGuru\LaravelUser\Models\UserInstanceRole;
use InternetGuru\LaravelUser\Notifications\InstanceRequestApprovedNotification;
use InternetGuru\LaravelUser\Notifications\InstanceRequestNotification;
use InternetGuru\LaravelUser\Support\InstanceContext;
use InternetGuru\LaravelUser\Support\InstanceMemberships;
use ReflectionMethod;
use SensitiveParameter;
use Tests\InstanceTestCase;

class InstanceMembershipsTest extends InstanceTestCase
{
    public function test_a_user_holds_different_roles_in_different_instances()
    {
        $bistro = $this->team('Bistro');
        $bakery = $this->team('Bakery');
        $user = $this->member($bistro, Role::MANAGER);
        $this->memberships()->add($bakery, $user, Role::OPERATOR);

        $this->assertSame(Role::MANAGER, $user->instanceRole($bistro));
        $this->assertSame(Role::OPERATOR, $user->instanceRole($bakery));
        $this->assertNull($user->instanceRole($this->team('Elsewhere')));
    }

    public function test_a_member_keeps_the_lowest_role_in_the_application()
    {
        $team = $this->team();
        $user = $this->member($team, Role::MANAGER);

        $this->assertTrue($user->isManagerPlusIn($team));
        $this->assertTrue($user->isManagerIn($team));
        $this->assertTrue($user->isSupervisorPlusIn($team));
        $this->assertTrue($user->isMemberOf($team));
        $this->assertFalse($user->isManagerPlus());
        $this->assertSame(Role::CUSTOMER, $user->refresh()->role);
    }

    public function test_a_role_in_the_application_gives_nothing_in_an_instance()
    {
        $team = $this->team();
        $manager = User::factory()->withRole(Role::MANAGER)->create();

        $this->assertFalse($manager->isOperatorPlusIn($team));
        $this->assertFalse($manager->can('manageMembers', [UserInstanceRole::class, $team]));
    }

    public function test_an_administrator_of_the_application_looks_after_every_instance()
    {
        $team = $this->team();
        $operator = $this->member($team, Role::OPERATOR);
        $admin = User::factory()->withRole(Role::ADMIN)->create();

        $this->assertTrue($admin->can('manageMembers', [UserInstanceRole::class, $team]));

        $this->memberships()->changeRole($this->membership($team, $operator), Role::MANAGER, $admin);

        $this->assertSame(Role::MANAGER, $this->membership($team, $operator)->role);
    }

    public function test_only_declared_roles_are_held_in_an_instance()
    {
        $this->expectException(InstanceMembershipException::class);

        $this->memberships()->add($this->team(), $this->customer(), Role::ADMIN);
    }

    public function test_joining_again_never_moves_a_member_down()
    {
        $team = $this->team();
        $user = $this->member($team, Role::SUPERVISOR);

        $this->memberships()->add($team, $user, Role::OPERATOR);
        $this->assertSame(Role::SUPERVISOR, $this->membership($team, $user)->role);

        $this->memberships()->add($team, $user, Role::MANAGER);
        $this->assertSame(Role::MANAGER, $this->membership($team, $user)->role);
        $this->assertSame(1, UserInstanceRole::count());
    }

    public function test_the_role_is_asked_from_the_database_once_per_request_and_again_after_a_change()
    {
        $team = $this->team();
        $user = $this->member($team, Role::OPERATOR);

        DB::enableQueryLog();
        $user->instanceRole($team);
        $user->instanceRole($team);
        $user->isManagerPlusIn($team);
        $this->assertCount(1, DB::getQueryLog());
        DB::disableQueryLog();

        $this->memberships()->changeRole($this->membership($team, $user), Role::SUPERVISOR);

        $this->assertSame(Role::SUPERVISOR, $user->instanceRole($team));
    }

    public function test_what_a_request_knows_about_instances_does_not_reach_the_next_one()
    {
        $team = $this->team();
        app(InstanceContext::class)->setCurrent($team);
        $this->assertTrue($team->is(app(InstanceContext::class)->current()));

        // What Octane does between two requests
        $this->app->forgetScopedInstances();

        $this->assertNull(app(InstanceContext::class)->current());
    }

    public function test_a_manager_is_made_only_by_a_manager()
    {
        $team = $this->team();
        $manager = $this->member($team, Role::MANAGER);
        $supervisor = $this->member($team, Role::SUPERVISOR);
        $operator = $this->member($team, Role::OPERATOR);

        try {
            $this->memberships()->changeRole($this->membership($team, $operator), Role::MANAGER, $supervisor);
            $this->fail('A supervisor promoted a member to manager.');
        } catch (AuthorizationException) {
            $this->assertSame(Role::OPERATOR, $this->membership($team, $operator)->role);
        }

        $this->memberships()->changeRole($this->membership($team, $operator), Role::MANAGER, $manager);

        $this->assertSame(Role::MANAGER, $this->membership($team, $operator)->role);
    }

    public function test_nobody_gives_or_touches_a_role_above_their_own()
    {
        $team = $this->team();
        $manager = $this->member($team, Role::MANAGER);
        $supervisor = $this->member($team, Role::SUPERVISOR);
        $operator = $this->member($team, Role::OPERATOR);
        // An application that lets supervisors look after members
        Gate::before(fn (User $user, string $ability) => $ability === 'manageMembers' && $user->is($supervisor) ? true : null);

        $this->memberships()->changeRole($this->membership($team, $operator), Role::SUPERVISOR, $supervisor);
        $this->assertSame(Role::SUPERVISOR, $this->membership($team, $operator)->role);

        foreach ([[$operator, Role::MANAGER], [$manager, Role::OPERATOR]] as [$target, $role]) {
            try {
                $this->memberships()->changeRole($this->membership($team, $target), $role, $supervisor);
                $this->fail('A supervisor reached above their own role.');
            } catch (InstanceMembershipException) {
                $this->assertNotSame($role, $this->membership($team, $target)->role);
            }
        }
    }

    public function test_the_last_manager_is_neither_demoted_nor_removed()
    {
        $team = $this->team();
        $manager = $this->member($team, Role::MANAGER);
        $this->member($team, Role::OPERATOR);
        $membership = $this->membership($team, $manager);

        foreach ([
            fn () => $this->memberships()->changeRole($membership, Role::OPERATOR, $manager),
            fn () => $this->memberships()->remove($membership, $manager),
            fn () => $this->memberships()->remove($membership),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('The last manager is gone.');
            } catch (InstanceMembershipException $e) {
                $this->assertSame(__('ig-user::instances.error.last-manager', ['instance' => 'Corner Bistro']), $e->getMessage());
            }
        }

        $this->assertSame(Role::MANAGER, $this->membership($team, $manager)->role);
    }

    public function test_of_two_managers_one_may_go_and_the_other_then_stays()
    {
        $team = $this->team();
        $first = $this->member($team, Role::MANAGER);
        $second = $this->member($team, Role::MANAGER);

        $this->memberships()->remove($this->membership($team, $first), $second);
        $this->assertNull($this->membership($team, $first));

        $this->expectException(InstanceMembershipException::class);
        $this->memberships()->remove($this->membership($team, $second), $second);
    }

    public function test_the_manager_count_is_read_from_the_database_not_from_the_loaded_models()
    {
        $team = $this->team();
        $first = $this->member($team, Role::MANAGER);
        $second = $this->member($team, Role::MANAGER);
        $stale = $this->membership($team, $first);
        // As another request would: the other manager is gone, past everything this one has loaded
        DB::table('user_instance_roles')->where('user_id', $second->id)->delete();

        $this->expectException(InstanceMembershipException::class);
        $this->memberships()->changeRole($stale, Role::OPERATOR, $first);
    }

    public function test_anyone_may_leave_and_only_a_manager_removes_others()
    {
        $team = $this->team();
        $this->member($team, Role::MANAGER);
        $supervisor = $this->member($team, Role::SUPERVISOR);
        $operator = $this->member($team, Role::OPERATOR);

        try {
            $this->memberships()->remove($this->membership($team, $operator), $supervisor);
            $this->fail('A supervisor removed a member.');
        } catch (AuthorizationException) {
            $this->assertNotNull($this->membership($team, $operator));
        }

        $this->memberships()->remove($this->membership($team, $operator), $operator);

        $this->assertNull($this->membership($team, $operator));
    }

    public function test_adding_and_removing_a_member_fire_events_once_the_change_is_stored()
    {
        $team = $this->team();
        $this->member($team, Role::MANAGER);
        $heard = [];
        Event::listen(InstanceMemberAdded::class, function (InstanceMemberAdded $event) use (&$heard) {
            $heard[] = ['added', $event->membership->user_id];
        });
        Event::listen(InstanceMemberRemoved::class, function (InstanceMemberRemoved $event) use (&$heard, $team) {
            $heard[] = ['removed', $event->membership->user_id, $event->membership->role, $event->membership->resolveInstance()?->is($team)];
        });

        $operator = $this->member($team, Role::OPERATOR);
        $this->memberships()->remove($this->membership($team, $operator));

        $this->assertSame([['added', $operator->id], ['removed', $operator->id, Role::OPERATOR, true]], $heard);
    }

    public function test_deleting_an_account_removes_its_memberships_with_the_event()
    {
        Event::fake([InstanceMemberRemoved::class]);
        $team = $this->team();
        $operator = $this->member($team, Role::OPERATOR);

        $operator->delete();

        $this->assertSame(0, UserInstanceRole::count());
        Event::assertDispatched(InstanceMemberRemoved::class, fn (InstanceMemberRemoved $event) => $event->membership->user_id === $operator->id);
    }

    public function test_the_account_of_the_last_manager_is_not_deleted()
    {
        $team = $this->team();
        $manager = $this->member($team, Role::MANAGER);
        $this->member($team, Role::OPERATOR);

        try {
            $manager->delete();
            $this->fail('The account of the last manager is gone.');
        } catch (InstanceMembershipException $e) {
            $this->assertSame(__('ig-user::instances.error.last-manager-account', ['instance' => 'Corner Bistro']), $e->getMessage());
            $this->assertTrue($manager->exists);
            $this->assertSame(Role::MANAGER, $this->membership($team, $manager)->role);
        }

        $this->member($team, Role::MANAGER);
        $manager->delete();

        $this->assertNull(User::find($manager->id));
        $this->assertNull($this->membership($team, $manager));
    }

    public function test_deleting_an_instance_takes_its_members_invitations_and_requests_along()
    {
        Notification::fake();
        $team = $this->team();
        $other = $this->team('Other');
        $manager = $this->member($team, Role::MANAGER);
        $this->member($other, Role::MANAGER);
        $this->memberships()->invite($team, 'new@example.com', Role::OPERATOR, $manager);
        $this->memberships()->request($team, $this->customer());

        $team->delete();

        $this->assertSame(1, UserInstanceRole::count());
        $this->assertSame(0, $team->instanceInvitations()->count());
        $this->assertSame(0, UserInstanceRequest::count());
        $this->assertSame(1, $other->instanceMemberships()->count());
    }

    public function test_a_request_to_join_waits_once_and_tells_the_managers()
    {
        Notification::fake();
        $team = $this->team();
        $manager = $this->member($team, Role::MANAGER);
        $operator = $this->member($team, Role::OPERATOR);
        $user = $this->customer();

        $this->memberships()->request($team, $user);
        $this->memberships()->request($team, $user);

        $this->assertSame(1, UserInstanceRequest::query()->forInstance($team)->pending()->count());
        Notification::assertSentToTimes($manager, InstanceRequestNotification::class, 1);
        Notification::assertNotSentTo($operator, InstanceRequestNotification::class);
        $this->assertNull($user->instanceRole($team));
    }

    public function test_only_a_few_requests_of_one_user_wait_at_a_time()
    {
        Notification::fake();
        $user = $this->customer();
        foreach (range(1, 3) as $number) {
            $this->memberships()->request($this->team("Team $number"), $user);
        }

        try {
            $this->memberships()->request($this->team('One too many'), $user);
            $this->fail('A fourth request waits.');
        } catch (InstanceMembershipException $e) {
            $this->assertSame(__('ig-user::instances.error.too-many-requests'), $e->getMessage());
            $this->assertSame(3, UserInstanceRequest::count());
        }
    }

    public function test_a_request_nobody_settled_expires_and_may_be_made_again()
    {
        Notification::fake();
        $team = $this->team();
        $manager = $this->member($team, Role::MANAGER);
        $user = $this->customer();
        $request = $this->memberships()->request($team, $user);

        $this->travel(31)->days();

        $this->assertSame(0, UserInstanceRequest::query()->pending()->count());
        try {
            $this->memberships()->approve($request, Role::OPERATOR, $manager);
            $this->fail('An expired request was confirmed.');
        } catch (InstanceMembershipException) {
            $this->assertNull($this->membership($team, $user));
        }

        $this->memberships()->request($team, $user);

        $this->assertSame(1, UserInstanceRequest::query()->pending()->count());
        $this->assertSame(1, UserInstanceRequest::count());
    }

    public function test_becoming_a_member_another_way_settles_the_waiting_request()
    {
        Notification::fake();
        $team = $this->team();
        $other = $this->team('Other');
        $manager = $this->member($team, Role::MANAGER);
        $user = $this->customer();
        $this->memberships()->request($team, $user);
        $this->memberships()->request($other, $user);
        [, $link] = $this->memberships()->invite($team, 'new@example.com', Role::OPERATOR, $manager);
        parse_str((string) parse_url($link, PHP_URL_QUERY), $query);

        $this->memberships()->accept($query['token'], $user);

        $this->assertSame(0, UserInstanceRequest::query()->forInstance($team)->count());
        $this->assertSame(1, UserInstanceRequest::query()->forInstance($other)->count());
    }

    public function test_settled_invitations_and_requests_are_pruned_after_a_while()
    {
        Notification::fake();
        $team = $this->team();
        $manager = $this->member($team, Role::MANAGER);
        [$revoked] = $this->memberships()->invite($team, 'gone@example.com', Role::OPERATOR, $manager);
        $this->memberships()->revoke($revoked, $manager);
        $this->memberships()->invite($team, 'late@example.com', Role::OPERATOR, $manager);
        $this->memberships()->decline($this->memberships()->request($team, $this->customer()), $manager);
        $this->memberships()->request($team, $this->customer());

        $this->travel(20)->days();
        [$fresh] = $this->memberships()->invite($team, 'new@example.com', Role::OPERATOR, $manager);
        $waiting = $this->memberships()->request($team, $this->customer());
        $this->artisan('model:prune', ['--model' => [UserInstanceInvitation::class, UserInstanceRequest::class]]);
        $this->assertSame(3, UserInstanceInvitation::count());
        $this->assertSame(3, UserInstanceRequest::count());

        $this->travel(25)->days();
        $this->artisan('model:prune', ['--model' => [UserInstanceInvitation::class, UserInstanceRequest::class]]);

        // Kept: the invitation and the request made 25 days ago, and the request that expired only 15 days ago
        $this->assertSame([$fresh->id], UserInstanceInvitation::pluck('id')->all());
        $this->assertSame(2, UserInstanceRequest::count());
        $this->assertNotNull(UserInstanceRequest::find($waiting->id));
    }

    public function test_pruning_runs_daily_while_the_feature_is_on()
    {
        $commands = array_map(fn ($event) => $event->command, app(Schedule::class)->events());

        $this->assertCount(1, array_filter($commands, fn (?string $command) => str_contains((string) $command, 'model:prune') && str_contains((string) $command, 'UserInstanceInvitation')));
    }

    public function test_the_label_of_an_application_role_with_a_variant_of_its_own_is_drawn()
    {
        $html = formatInstanceRoleLabel(TeamRole::OWNER);

        $this->assertStringContainsString('Owner', $html);
        $this->assertStringContainsString('ig-label', $html);
        $this->assertStringContainsString('Helper', formatInstanceRoleLabel(TeamRole::HELPER));
    }

    public function test_a_secret_stays_out_of_stack_traces()
    {
        foreach ([[InstanceMemberships::class, 'accept'], [InstanceMemberships::class, 'findInvitation'], [UserInstanceInvitation::class, 'hashToken']] as [$class, $method]) {
            $parameter = (new ReflectionMethod($class, $method))->getParameters()[0];

            $this->assertNotEmpty($parameter->getAttributes(SensitiveParameter::class), "$class::$method");
        }
    }

    public function test_a_member_does_not_ask_to_join()
    {
        $team = $this->team();
        $operator = $this->member($team, Role::OPERATOR);

        $this->expectException(InstanceMembershipException::class);
        $this->memberships()->request($team, $operator);
    }

    public function test_a_manager_confirms_a_request_in_a_role_below_manager()
    {
        Notification::fake();
        $team = $this->team();
        $manager = $this->member($team, Role::MANAGER);
        $user = $this->customer();
        $request = $this->memberships()->request($team, $user);

        try {
            $this->memberships()->approve($request, Role::MANAGER, $manager);
            $this->fail('A request was confirmed as a manager.');
        } catch (InstanceMembershipException) {
            $this->assertNull($this->membership($team, $user));
        }

        $this->memberships()->approve($request, Role::SUPERVISOR, $manager);

        $this->assertSame(Role::SUPERVISOR, $this->membership($team, $user)->role);
        $this->assertSame(0, UserInstanceRequest::count());
        Notification::assertSentTo($user, InstanceRequestApprovedNotification::class);
    }

    public function test_the_approver_role_is_checked_again_when_the_request_is_confirmed()
    {
        Notification::fake();
        $team = $this->team();
        $this->member($team, Role::MANAGER);
        $approver = $this->member($team, Role::MANAGER);
        $user = $this->customer();
        $request = $this->memberships()->request($team, $user);
        // The request remembers the approver as a manager; meanwhile someone else demoted them
        $this->assertTrue($approver->isManagerPlusIn($team));
        DB::table('user_instance_roles')->where('user_id', $approver->id)->update(['role' => Role::OPERATOR->value]);
        $this->assertTrue($approver->isManagerPlusIn($team));

        try {
            $this->memberships()->approve($request, Role::OPERATOR, $approver);
            $this->fail('A demoted manager confirmed a request.');
        } catch (AuthorizationException) {
            $this->assertNull($this->membership($team, $user));
            $this->assertSame(1, UserInstanceRequest::query()->pending()->count());
        }
    }

    public function test_a_declined_request_may_be_repeated_only_after_a_while()
    {
        Notification::fake();
        $team = $this->team();
        $manager = $this->member($team, Role::MANAGER);
        $user = $this->customer();
        $request = $this->memberships()->request($team, $user);

        $this->memberships()->decline($request, $manager);
        $this->assertSame(0, UserInstanceRequest::query()->pending()->count());

        try {
            $this->memberships()->request($team, $user);
            $this->fail('A declined request was repeated at once.');
        } catch (InstanceMembershipException $e) {
            $this->assertSame(__('ig-user::instances.error.request-too-soon', ['instance' => 'Corner Bistro']), $e->getMessage());
        }

        $this->travel(8)->days();
        $this->memberships()->request($team, $user);

        $this->assertSame(1, UserInstanceRequest::query()->pending()->count());
        Notification::assertSentToTimes($manager, InstanceRequestNotification::class, 2);
    }

    public function test_a_settled_request_is_not_settled_again()
    {
        Notification::fake();
        $team = $this->team();
        $manager = $this->member($team, Role::MANAGER);
        $request = $this->memberships()->request($team, $this->customer());
        $this->memberships()->decline($request, $manager);

        $this->expectException(InstanceMembershipException::class);
        $this->memberships()->approve($request, Role::OPERATOR, $manager);
    }
}
