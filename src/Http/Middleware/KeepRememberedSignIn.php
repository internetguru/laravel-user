<?php

namespace InternetGuru\LaravelUser\Http\Middleware;

use Closure;
use Illuminate\Auth\Recaller;
use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use InternetGuru\LaravelUser\Auth\LegacyUserId;
use Symfony\Component\HttpFoundation\Response;

class KeepRememberedSignIn
{
    public function handle(Request $request, Closure $next): Response
    {
        $guard = auth()->guard();
        if (! $guard instanceof SessionGuard) {
            return $next($request);
        }

        $user = $guard->user();
        if ($user) {
            $this->replaceLegacySessionId($guard, $user);

            if ($guard->viaRemember() || $this->cookieNamesLegacyId($guard, $request, $user)) {
                $this->renew($guard, $user);
            }

            return $next($request);
        }

        // An account that is gone must not leave its id behind for auth()->id()
        if ($guard->getSession()->has($guard->getName())) {
            $guard->getSession()->forget($guard->getName());
        }

        if ($request->isMethod('GET') && $this->namesUserHere($guard, $request)) {
            return $this->noticeEndedSignIn($guard, $request, $next);
        }

        return $next($request);
    }

    // Another application on the same host sends its own cookie: unreadable here, or naming a user this one does not have
    private function namesUserHere(SessionGuard $guard, Request $request): bool
    {
        $recaller = new Recaller((string) $request->cookies->get($guard->getRecallerName()));
        if (! $recaller->valid()) {
            return false;
        }

        return $guard->getProvider()->retrieveById($recaller->id()) !== null;
    }

    // Only a number that maps to this very user, so a login for one request or an impersonation stays as it is
    private function replaceLegacySessionId(SessionGuard $guard, Authenticatable $user): void
    {
        $stored = $guard->getSession()->get($guard->getName());

        if (LegacyUserId::isLegacy($stored) && LegacyUserId::resolve($stored) === $user->getAuthIdentifier()) {
            $guard->getSession()->put($guard->getName(), $user->getAuthIdentifier());
        }
    }

    private function cookieNamesLegacyId(SessionGuard $guard, Request $request, Authenticatable $user): bool
    {
        $recaller = new Recaller((string) $request->cookies->get($guard->getRecallerName()));
        if (! $recaller->valid() || $recaller->id() === (string) $user->getAuthIdentifier()) {
            return false;
        }

        $owner = $guard->getProvider()->retrieveByToken($recaller->id(), $recaller->token());

        return $owner instanceof Model && $user instanceof Model && $owner->is($user);
    }

    private function renew(SessionGuard $guard, Authenticatable $user): void
    {
        $value = $user->getAuthIdentifier() . '|' . $user->getRememberToken() . '|' . $guard->hashPasswordForCookie($user->getAuthPassword());
        Cookie::queue(Cookie::forever($guard->getRecallerName(), $value));
    }

    private function noticeEndedSignIn(SessionGuard $guard, Request $request, Closure $next): Response
    {
        if (! config('ig-user.login', true)) {
            Cookie::queue(Cookie::forget($guard->getRecallerName()));

            return $next($request);
        }

        $notice = __('ig-user::auth.signed-out', ['url' => route('login')]);
        session()->now('warning', [...(array) session('warning', []), $notice]);
        $response = $next($request);

        // Kept until a page shows the notice, so a redirect, an error page or a page without messages passes it on
        if (str_contains((string) $response->getContent(), $notice)) {
            Cookie::queue(Cookie::forget($guard->getRecallerName()));
        }

        return $response;
    }
}
