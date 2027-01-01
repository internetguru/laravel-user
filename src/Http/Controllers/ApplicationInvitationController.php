<?php

namespace InternetGuru\LaravelUser\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\Rule;
use InternetGuru\LaravelCommon\Support\EmailRule;
use InternetGuru\LaravelUser\Exceptions\InstanceMembershipException;
use InternetGuru\LaravelUser\Models\UserInstanceInvitation;
use InternetGuru\LaravelUser\Support\Application;
use InternetGuru\LaravelUser\Support\ApplicationMemberships;

/** Invitations to a role in the whole application; accepting one goes through the link of InstanceInvitationController. */
class ApplicationInvitationController extends Controller
{
    public function store(Request $request, ApplicationMemberships $memberships): RedirectResponse
    {
        $request->validate([
            'email' => ['required', 'string', 'email:rfc', 'max:255'],
            'role' => ['required', Rule::enum(User::roles())],
        ]);

        try {
            [$invitation, $url] = $memberships->invite(
                $request->input('email'),
                User::roles()::from($request->input('role')),
                $this->user($request),
            );
        } catch (InstanceMembershipException $e) {
            return back()->withInput()->withErrors(e($e->getMessage()));
        }

        [$type, $message] = match (true) {
            ! $memberships->mailsInvitationTo($invitation->email) => ['success', __('ig-user::instances.invitations.made', ['email' => e($invitation->email)])],
            EmailRule::isBroken() => ['warning', __('ig-user::instances.invitations.blocked', ['email' => e($invitation->email)])],
            default => ['success', __('ig-user::instances.invitations.sent', ['email' => e($invitation->email)])],
        };

        return back()
            ->with($type, $message)
            ->with(InstanceInvitationController::LINK_FLASH_KEY, [
                'instance_type' => Application::TYPE,
                'instance_id' => Application::KEY,
                'email' => $invitation->email,
                'url' => Crypt::encryptString($url),
            ]);
    }

    public function revoke(Request $request, ApplicationMemberships $memberships, string $invitation): RedirectResponse
    {
        $pending = UserInstanceInvitation::query()->forApplication()->findOrFail($invitation);
        $memberships->revoke($pending, $this->user($request));

        return back()->with('success', __('ig-user::instances.invitations.revoked', ['email' => e($pending->email)]));
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
