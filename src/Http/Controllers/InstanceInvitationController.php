<?php

namespace InternetGuru\LaravelUser\Http\Controllers;

use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use InternetGuru\LaravelCommon\Support\EmailRule;
use InternetGuru\LaravelUser\Exceptions\InstanceMembershipException;
use InternetGuru\LaravelUser\Models\UserInstanceInvitation;
use InternetGuru\LaravelUser\Models\UserInstanceRole;
use InternetGuru\LaravelUser\Support\Application;
use InternetGuru\LaravelUser\Support\ApplicationMemberships;
use InternetGuru\LaravelUser\Support\InstanceMemberships;
use InternetGuru\LaravelUser\Support\Instances;
use Symfony\Component\HttpFoundation\Response;

class InstanceInvitationController extends Controller
{
    /** Holds the encrypted secret of the link being looked at, once it has left the address */
    public const SESSION_KEY = 'ig-user.instance_invitation';

    /** Flashed for one page after an invitation is made: the only time its link can be shown */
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
            return back()->withInput()->withErrors(e($e->getMessage()));
        }

        [$type, $message] = match (true) {
            ! $memberships->mailsInvitationTo($invitation->email) => ['success', __('ig-user::instances.invitations.made', ['email' => e($invitation->email)])],
            EmailRule::isBroken() => ['warning', __('ig-user::instances.invitations.blocked', ['email' => e($invitation->email)])],
            default => ['success', __('ig-user::instances.invitations.sent', ['email' => e($invitation->email)])],
        };

        return back()
            ->with($type, $message)
            ->with(self::LINK_FLASH_KEY, [
                'instance_type' => Instances::alias($instance),
                'instance_id' => $instance->getKey(),
                'email' => $invitation->email,
                'url' => Crypt::encryptString($url),
            ]);
    }

    public function revoke(Request $request, InstanceMemberships $memberships, string $instanceType, string $instanceKey, string $invitation): RedirectResponse
    {
        $instance = Instances::findOrFail($instanceType, $instanceKey);
        Gate::authorize('invite', [UserInstanceRole::class, $instance]);

        $pending = UserInstanceInvitation::query()->forInstance($instance)->findOrFail($invitation);
        $memberships->revoke($pending, $this->user($request));

        return back()->with('success', __('ig-user::instances.invitations.revoked', ['email' => e($pending->email)]));
    }

    public function show(Request $request, InstanceMemberships $memberships, ApplicationMemberships $application): Response
    {
        $address = route('instances.invitation.show');

        if ($request->query->has('token')) {
            return $this->moveSecretOutOfAddress($request, $address);
        }

        $token = $this->secret($request);
        $invitation = $token === null ? null : $memberships->findInvitation($token);
        // A link into an instance leads nowhere while the application has instances off
        $instance = Instances::enabled() ? $invitation?->resolveInstance() : null;
        $role = match (true) {
            $invitation === null => null,
            $invitation->isForApplication() => $application->redeemableRole($invitation),
            $instance !== null => $invitation->role,
            default => null,
        };
        $valid = $invitation !== null && $role !== null;
        /** @var User|null $user */
        $user = $request->user();

        if ($valid && $user === null) {
            redirect()->setIntendedUrl($address);
        }

        return response()
            ->view('ig-common::layouts.base', [
                'view' => 'instances.invitation',
                'prefix' => 'ig-user::',
                'props' => [
                    'invitation' => $valid ? $invitation : null,
                    'instance' => $instance,
                    'targetName' => $instance === null ? Application::name() : Instances::name($instance),
                    'roleLabel' => $role === null ? '' : ($instance === null ? Application::roleLabel($role) : Instances::roleLabel($role)),
                    'mayRedeem' => $valid && $user !== null && $memberships->mayRedeem($invitation, $user),
                ],
            ], $valid ? 200 : 404)
            ->header('Referrer-Policy', 'no-referrer');
    }

    public function accept(Request $request, InstanceMemberships $memberships, ApplicationMemberships $application): RedirectResponse
    {
        $token = $this->secret($request) ?? '';

        try {
            if ($memberships->findInvitation($token)?->isForApplication() === true) {
                $user = $application->accept($token, $this->user($request));
                $request->session()->forget(self::SESSION_KEY);

                return redirect()->to(Application::url())->with('success', __('ig-user::instances.invitation.app.accepted', [
                    'role' => Application::roleLabel($user->role),
                    'app' => Application::name(),
                ]));
            }

            if (! Instances::enabled()) {
                throw InstanceMembershipException::invitationInvalid();
            }
            $membership = $memberships->accept($token, $this->user($request));
        } catch (InstanceMembershipException $e) {
            return redirect()->route('instances.invitation.show')->withErrors(e($e->getMessage()));
        }

        $request->session()->forget(self::SESSION_KEY);
        $instance = $membership->resolveInstance();

        return redirect()
            ->to($instance === null ? url('/') : Instances::url($instance))
            ->with('success', __('ig-user::instances.invitation.accepted', [
                'role' => Instances::roleLabel($membership->role),
                'instance' => $instance === null ? '' : e(Instances::name($instance)),
            ]));
    }

    /** The page a browser renders, measures and leaves never has the secret in its address. */
    private function moveSecretOutOfAddress(Request $request, string $address): RedirectResponse
    {
        $token = $request->query('token');
        $request->session()->forget(self::SESSION_KEY);

        if (is_string($token) && strlen($token) === UserInstanceInvitation::TOKEN_LENGTH) {
            $request->session()->put(self::SESSION_KEY, Crypt::encryptString($token));
        }

        // The session records this request's address as the previous page once it is answered, which sign-in forms print
        $request->query->remove('token');
        $request->server->set('QUERY_STRING', http_build_query($request->query->all()));

        return redirect()->to($address)->header('Referrer-Policy', 'no-referrer');
    }

    private function secret(Request $request): ?string
    {
        $stored = $request->session()->get(self::SESSION_KEY);

        try {
            return is_string($stored) ? Crypt::decryptString($stored) : null;
        } catch (DecryptException) {
            return null;
        }
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
