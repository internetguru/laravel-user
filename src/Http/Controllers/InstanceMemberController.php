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
            'member_role' => ['required', Rule::enum(User::roles())],
        ]);
        $member = UserInstanceRole::query()->forInstance($instance)->findOrFail($membership);
        $user = $this->user($request);

        try {
            $memberships->changeRole($member, User::roles()::from($request->input('member_role')), $user);
        } catch (InstanceMembershipException $e) {
            return back()->withErrors(e($e->getMessage()));
        }

        // Someone who gave up their own role would be sent back to a screen they may no longer see
        $target = $user->can('manageMembers', [UserInstanceRole::class, $instance]) ? back() : redirect()->to(Instances::url($instance));

        return $target->with('success', __('ig-user::instances.members.updated', ['name' => e((string) $member->user?->name)]));
    }

    public function remove(Request $request, InstanceMemberships $memberships, string $instanceType, string $instanceKey, string $membership): RedirectResponse
    {
        $instance = Instances::findOrFail($instanceType, $instanceKey);
        $user = $this->user($request);
        $own = UserInstanceRole::query()->forInstance($instance)->where('user_id', $user->getKey())->find($membership);

        // Refused before the membership is looked up, so the answer does not tell which ones exist
        if ($own === null) {
            Gate::authorize('manageMembers', [UserInstanceRole::class, $instance]);
        }
        $member = $own ?? UserInstanceRole::query()->forInstance($instance)->findOrFail($membership);

        try {
            $memberships->remove($member, $user);
        } catch (InstanceMembershipException $e) {
            return back()->withErrors(e($e->getMessage()));
        }

        if ($own !== null) {
            return redirect()->route('users.show', $user)
                ->with('success', __('ig-user::instances.members.left', ['instance' => e(Instances::name($instance))]));
        }

        return back()->with('success', __('ig-user::instances.members.removed', ['name' => e((string) $member->user?->name)]));
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
