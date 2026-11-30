<?php

namespace InternetGuru\LaravelUser\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InternetGuru\LaravelUser\Exceptions\InstanceMembershipException;
use InternetGuru\LaravelUser\Models\UserInstanceRole;
use InternetGuru\LaravelUser\Support\InstanceMemberships;
use InternetGuru\LaravelUser\Support\Instances;

class InstanceMemberController extends Controller
{
    public function index(string $instanceType, string $instanceKey): View
    {
        $instance = Instances::findOrFail($instanceType, $instanceKey);
        Gate::authorize('manageMembers', [UserInstanceRole::class, $instance]);

        return view('ig-common::layouts.base', [
            'view' => 'instances.members',
            'prefix' => 'ig-user::',
            'title' => __('ig-user::instances.members.title', ['instance' => Instances::name($instance)]),
            'props' => compact('instance'),
        ]);
    }

    public function update(Request $request, InstanceMemberships $memberships, string $instanceType, string $instanceKey, string $membership): RedirectResponse
    {
        $instance = Instances::findOrFail($instanceType, $instanceKey);
        Gate::authorize('manageMembers', [UserInstanceRole::class, $instance]);

        $request->validate([
            'role' => ['required', Rule::enum(User::roles())],
        ]);
        $member = UserInstanceRole::query()->forInstance($instance)->findOrFail($membership);

        try {
            $memberships->changeRole($member, User::roles()::from($request->input('role')), $this->user($request));
        } catch (InstanceMembershipException $e) {
            return back()->withErrors($e->getMessage());
        }

        return back()->with('success', __('ig-user::instances.members.updated', ['name' => (string) $member->user?->name]));
    }

    /**
     * Remove a member, or leave: the service lets anyone remove themselves and asks the policy
     * about anyone else.
     */
    public function remove(Request $request, InstanceMemberships $memberships, string $instanceType, string $instanceKey, string $membership): RedirectResponse
    {
        $instance = Instances::findOrFail($instanceType, $instanceKey);
        $member = UserInstanceRole::query()->forInstance($instance)->findOrFail($membership);
        $user = $this->user($request);
        $leaving = $user->is($member->user);

        if (! $leaving) {
            Gate::authorize('manageMembers', [UserInstanceRole::class, $instance]);
        }

        try {
            $memberships->remove($member, $user);
        } catch (InstanceMembershipException $e) {
            return back()->withErrors($e->getMessage());
        }

        if ($leaving) {
            return redirect()->to('/')->with('success', __('ig-user::instances.members.left', ['instance' => Instances::name($instance)]));
        }

        return back()->with('success', __('ig-user::instances.members.removed', ['name' => (string) $member->user?->name]));
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
