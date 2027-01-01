<?php

namespace InternetGuru\LaravelUser\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use InternetGuru\LaravelCommon\Support\EmailRule;
use InternetGuru\LaravelUser\Exceptions\InstanceMembershipException;
use InternetGuru\LaravelUser\Models\UserInstanceRequest;
use InternetGuru\LaravelUser\Models\UserInstanceRole;
use InternetGuru\LaravelUser\Support\InstanceMemberships;
use InternetGuru\LaravelUser\Support\Instances;

class InstanceRequestController extends Controller
{
    public function store(Request $request, InstanceMemberships $memberships, string $instanceType, string $instanceKey): RedirectResponse
    {
        $instance = Instances::findOrFail($instanceType, $instanceKey);
        Gate::authorize('requestToJoin', [UserInstanceRole::class, $instance]);

        try {
            $memberships->request($instance, $this->user($request));
        } catch (InstanceMembershipException $e) {
            return back()->withErrors(e($e->getMessage()));
        }

        if (EmailRule::isBroken()) {
            return back()->with('warning', __('ig-user::instances.request.blocked'));
        }
        $message = $memberships->hasManager($instance) ? 'ig-user::instances.request.sent' : 'ig-user::instances.request.sent.administrators';

        return back()->with('success', __($message, ['instance' => e(Instances::name($instance))]));
    }

    public function approve(Request $request, InstanceMemberships $memberships, string $instanceType, string $instanceKey, string $joinRequest): RedirectResponse
    {
        $instance = Instances::findOrFail($instanceType, $instanceKey);
        Gate::authorize('manageMembers', [UserInstanceRole::class, $instance]);

        $request->validate([
            'request_role' => ['required', Rule::enum(User::roles())],
        ]);
        $waiting = UserInstanceRequest::query()->forInstance($instance)->findOrFail($joinRequest);

        try {
            $membership = $memberships->approve($waiting, User::roles()::from($request->input('request_role')), $this->user($request));
        } catch (InstanceMembershipException $e) {
            return back()->withErrors(e($e->getMessage()));
        }

        return back()->with('success', __('ig-user::instances.requests.approved', ['name' => e((string) $membership->user?->name)]));
    }

    public function decline(Request $request, InstanceMemberships $memberships, string $instanceType, string $instanceKey, string $joinRequest): RedirectResponse
    {
        $instance = Instances::findOrFail($instanceType, $instanceKey);
        Gate::authorize('manageMembers', [UserInstanceRole::class, $instance]);

        $waiting = UserInstanceRequest::query()->forInstance($instance)->findOrFail($joinRequest);

        try {
            $memberships->decline($waiting, $this->user($request));
        } catch (InstanceMembershipException $e) {
            return back()->withErrors(e($e->getMessage()));
        }

        return back()->with('success', __('ig-user::instances.requests.declined', ['name' => e((string) $waiting->user?->name)]));
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
