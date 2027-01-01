<?php

namespace InternetGuru\LaravelUser\Http\Middleware;

use Closure;
use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use InternetGuru\LaravelUser\Models\User;
use InternetGuru\LaravelUser\Support\DeviceSignIns;
use Symfony\Component\HttpFoundation\Response;

/** Ends a session whose account has signed out its other devices since; runs before the routes' own auth checks. */
class EndRevokedSignIn
{
    public function __construct(private DeviceSignIns $signIns) {}

    public function handle(Request $request, Closure $next): Response
    {
        $guard = auth()->guard();
        // Only a session: a remember-me cookie is checked against the token by Laravel
        if (! DeviceSignIns::enabled() || ! $guard instanceof SessionGuard || ! $request->hasSession() || ! $request->session()->has($guard->getName())) {
            return $next($request);
        }

        /** @var Authenticatable|null $user */
        $user = $guard->user();
        // Somebody set for this request only, as by an impersonation, did not start the session
        if (! $user instanceof User || $request->session()->get($guard->getName()) !== $user->getAuthIdentifier()) {
            return $next($request);
        }

        if ($this->signIns->isCurrent($user, $request)) {
            $this->signIns->recordActivity($user, $request);
        } else {
            $this->end($guard, $request);
        }

        return $next($request);
    }

    /**
     * Keeps the CSRF token: on the device that signed out the others, a request sent just before may
     * write the old session back, and its next one then returns by the new remember-me cookie.
     */
    private function end(SessionGuard $guard, Request $request): void
    {
        $session = $request->session();
        $kept = $session->only(['_token', 'locale']);

        $session->invalidate();
        $session->put($kept);
        $guard->forgetUser();
    }
}
