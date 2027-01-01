<?php

namespace InternetGuru\LaravelUser\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use InternetGuru\LaravelCommon\Support\EmailRule;
use InternetGuru\LaravelUser\Exceptions\InstanceMembershipException;
use InternetGuru\LaravelUser\Models\UserInstanceRequest;
use InternetGuru\LaravelUser\Support\Application;
use InternetGuru\LaravelUser\Support\ApplicationMemberships;

/** Requests for a role in the whole application, registered only with `ig-user.role_requests`. */
class ApplicationRequestController extends Controller
{
    public function store(Request $request, ApplicationMemberships $memberships): RedirectResponse
    {
        try {
            $memberships->request($this->user($request));
        } catch (InstanceMembershipException $e) {
            return back()->withErrors(e($e->getMessage()));
        }

        if (EmailRule::isBroken()) {
            return back()->with('warning', __('ig-user::instances.request.blocked'));
        }

        return back()->with('success', __('ig-user::instances.request.app.sent', ['app' => Application::name()]));
    }

    public function approve(Request $request, ApplicationMemberships $memberships, string $roleRequest): RedirectResponse
    {
        $request->validate([
            'request_role' => ['required', Rule::enum(User::roles())],
        ]);
        $waiting = UserInstanceRequest::query()->forApplication()->findOrFail($roleRequest);

        try {
            $user = $memberships->approve($waiting, User::roles()::from($request->input('request_role')), $this->user($request));
        } catch (InstanceMembershipException $e) {
            return back()->withErrors(e($e->getMessage()));
        }

        $message = $user->wasChanged('role')
            ? __('ig-user::instances.requests.app.approved', ['name' => e((string) $user->name)])
            : __('ig-user::instances.requests.app.unchanged', ['name' => e((string) $user->name)]);

        return back()->with('success', $message);
    }

    public function decline(Request $request, ApplicationMemberships $memberships, string $roleRequest): RedirectResponse
    {
        $waiting = UserInstanceRequest::query()->forApplication()->findOrFail($roleRequest);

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
