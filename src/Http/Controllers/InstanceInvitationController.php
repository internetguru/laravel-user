<?php

namespace InternetGuru\LaravelUser\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use InternetGuru\LaravelUser\Exceptions\InstanceMembershipException;
use InternetGuru\LaravelUser\Models\UserInstanceInvitation;
use InternetGuru\LaravelUser\Models\UserInstanceRole;
use InternetGuru\LaravelUser\Support\InstanceMemberships;
use InternetGuru\LaravelUser\Support\Instances;
use Symfony\Component\HttpFoundation\Response;

class InstanceInvitationController extends Controller
{
    /** Holds the secret of the link being looked at, so it leaves the address after the first request. */
    public const SESSION_KEY = 'ig-user.instance_invitation';

    /** Flashed once after an invitation is made: the only time its link can be shown. */
    public const LINK_FLASH_KEY = 'instance_invitation_link';

    public function store(Request $request, InstanceMemberships $memberships, string $instanceType, string $instanceKey): RedirectResponse
    {
        $instance = Instances::findOrFail($instanceType, $instanceKey);
        Gate::authorize('invite', [UserInstanceRole::class, $instance]);

        $request->validate([
            'email' => ['required', 'string', 'email:rfc', 'max:255'],
            'role' => ['required', Rule::enum(User::roles())],
        ]);

        try {
            [$invitation, $url] = $memberships->invite(
                $instance,
                $request->input('email'),
                User::roles()::from($request->input('role')),
                $this->user($request),
            );
        } catch (InstanceMembershipException $e) {
            return back()->withInput()->withErrors($e->getMessage());
        }

        return back()
            ->with('success', __('ig-user::instances.invitations.sent', ['email' => $invitation->email]))
            ->with(self::LINK_FLASH_KEY, ['email' => $invitation->email, 'url' => $url]);
    }

    public function revoke(Request $request, InstanceMemberships $memberships, string $instanceType, string $instanceKey, string $invitation): RedirectResponse
    {
        $instance = Instances::findOrFail($instanceType, $instanceKey);
        Gate::authorize('invite', [UserInstanceRole::class, $instance]);

        $pending = UserInstanceInvitation::query()->forInstance($instance)->findOrFail($invitation);
        $memberships->revoke($pending, $this->user($request));

        return back()->with('success', __('ig-user::instances.invitations.revoked', ['email' => $pending->email]));
    }

    /**
     * Show what an invitation offers, without using it up.
     *
     * The link carries the secret as `?token=`. The first request moves it into the session and
     * redirects to the same address without it, so the page a browser renders, measures and
     * leaves never has the secret in its address.
     */
    public function show(Request $request, InstanceMemberships $memberships): Response
    {
        $address = route('instances.invitation.show');
        $token = $request->query('token');

        if (is_string($token) && $token !== '') {
            $request->session()->put(self::SESSION_KEY, $token);

            return redirect()->to($address)->header('Referrer-Policy', 'no-referrer');
        }

        // The session still names the address with the secret as the previous page, which the sign-in forms print
        $request->session()->setPreviousUrl($address);

        $token = $request->session()->get(self::SESSION_KEY);
        $invitation = is_string($token) ? $memberships->findInvitation($token) : null;
        $instance = $invitation?->resolveInstance();
        /** @var User|null $user */
        $user = $request->user();

        if ($invitation !== null && $instance !== null && $user === null) {
            redirect()->setIntendedUrl($address);
        }

        return response()
            ->view('ig-common::layouts.base', [
                'view' => 'instances.invitation',
                'prefix' => 'ig-user::',
                'props' => [
                    'invitation' => $instance === null ? null : $invitation,
                    'instance' => $instance,
                    'mayRedeem' => $invitation !== null && $user !== null && $memberships->mayRedeem($invitation, $user),
                ],
            ], $instance === null ? 404 : 200)
            ->header('Referrer-Policy', 'no-referrer');
    }

    public function accept(Request $request, InstanceMemberships $memberships): RedirectResponse
    {
        $token = $request->session()->get(self::SESSION_KEY);

        try {
            $membership = $memberships->accept(is_string($token) ? $token : '', $this->user($request));
        } catch (InstanceMembershipException $e) {
            return redirect()->route('instances.invitation.show')->withErrors($e->getMessage());
        }

        $request->session()->forget(self::SESSION_KEY);
        $instance = $membership->resolveInstance();

        return redirect()
            ->to($instance === null ? url('/') : Instances::url($instance))
            ->with('success', __('ig-user::instances.invitation.accepted', [
                'role' => Instances::roleLabel($membership->role),
                'instance' => $instance === null ? '' : Instances::name($instance),
            ]));
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
