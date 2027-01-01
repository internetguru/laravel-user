<?php

namespace InternetGuru\LaravelUser\Support;

use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Recaller;
use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use InternetGuru\LaravelUser\Models\User;
use InternetGuru\LaravelUser\Models\UserDevice;

/**
 * The devices an account is signed in on, and a way to sign out all but one.
 *
 * All devices share the account's remember token. Each session keeps a hash of the one it started
 * with, so replacing the token ends the other sessions too, not only their remember-me cookies.
 */
class DeviceSignIns
{
    public const COOKIE = 'ig_device';

    private const SIGN_IN_KEY = 'ig-user.sign-in-key';

    private const RECORDED = 'ig-user.device-recorded';

    private const RECORD_EVERY_SECONDS = 300;

    // Everyone shares the accounts of a demo, so one visitor must not see or sign out the others
    public static function enabled(): bool
    {
        return ! config('app.demo');
    }

    public function signedIn(Login $event): void
    {
        $guard = auth()->guard();
        $request = request();
        if (! self::enabled()
            || ! $guard instanceof SessionGuard
            || $event->guard !== auth()->getDefaultDriver()
            || ! $event->user instanceof User
        ) {
            return;
        }

        // A sign-in without remembering has no token yet, and would be ended by the next one that makes it
        if ((string) $event->user->getRememberToken() === '') {
            $guard->getProvider()->updateRememberToken($event->user, Str::random(60));
        }

        $guard->getSession()->put(self::SIGN_IN_KEY, $this->signInKey($event->user));
        if ($request->hasSession()) {
            $this->record($event->user, $request, isNew: ! $guard->viaRemember());
        }
    }

    /** Whether the session started with the token the account has now; one from before this was kept has to prove it by its remember-me cookie. */
    public function isCurrent(User $user, Request $request): bool
    {
        $current = $this->signInKey($user);
        if ($current === null) {
            return true;
        }

        $stored = $request->session()->get(self::SIGN_IN_KEY);
        if (is_string($stored)) {
            return hash_equals($current, $stored);
        }

        if (! $this->isRememberedHere($user, $request)) {
            return false;
        }
        $request->session()->put(self::SIGN_IN_KEY, $current);

        return true;
    }

    public function recordActivity(User $user, Request $request): void
    {
        $recorded = $request->session()->get(self::RECORDED);
        $isRecent = is_array($recorded)
            && $recorded['at'] > now()->getTimestamp() - self::RECORD_EVERY_SECONDS
            && $recorded['ip'] === $request->ip();

        if (! $isRecent && $this->signInKey($user) !== null) {
            $this->record($user, $request);
        }
    }

    public function signOutOthers(User $user, SessionGuard $guard, Request $request): void
    {
        // Before the session changes, which a device without the cookie is told by
        $this->keepDeviceId($request);
        $guard->getProvider()->updateRememberToken($user, Str::random(60));
        // The old id stops working as well, should somebody have a copy of this session
        $request->session()->regenerate(destroy: true);
        $request->session()->put(self::SIGN_IN_KEY, $this->signInKey($user));
        self::remember($guard, $user);

        UserDevice::query()->where('user_id', $user->getKey())
            ->where('device_key', '!=', $this->deviceKey($request))
            ->delete();
        $this->record($user, $request);
    }

    /** For another person's account: one's own session would end as well. */
    public function signOutEverywhere(User $user, SessionGuard $guard): void
    {
        $guard->getProvider()->updateRememberToken($user, Str::random(60));
        UserDevice::query()->where('user_id', $user->getKey())->delete();
    }

    /** Signing out here only: the other devices stay signed in. */
    public function forget(User $user, Request $request): void
    {
        // Signing out must work even when the list of devices cannot be written
        rescue(fn () => UserDevice::query()->where('user_id', $user->getKey())
            ->where('device_key', $this->deviceKey($request))
            ->delete());
        Cookie::queue(Cookie::forget(self::COOKIE));
    }

    /**
     * This device first, then by the last activity.
     *
     * @return Collection<int, UserDevice>
     */
    public function of(User $user, Request $request): Collection
    {
        $thisDevice = $this->deviceKey($request);

        return UserDevice::query()
            ->where('user_id', $user->getKey())
            ->where('sign_in_key', $this->signInKey($user))
            ->orderByRaw('CASE WHEN device_key = ? THEN 0 ELSE 1 END', [$thisDevice])
            ->orderByDesc('active_at')
            ->get();
    }

    public function isThisDevice(UserDevice $device, Request $request): bool
    {
        return hash_equals($device->device_key, $this->deviceKey($request));
    }

    /** This device as the request shows it, for one that is not recorded. */
    public function unrecorded(Request $request): UserDevice
    {
        return new UserDevice(['ip_address' => $request->ip(), 'user_agent' => (string) $request->userAgent(), 'active_at' => now()]);
    }

    public static function remember(SessionGuard $guard, Authenticatable $user): void
    {
        $value = $user->getAuthIdentifier() . '|' . $user->getRememberToken() . '|' . $guard->hashPasswordForCookie($user->getAuthPassword());
        Cookie::queue(Cookie::forever($guard->getRecallerName(), $value));
    }

    private function record(User $user, Request $request, bool $isNew = false): void
    {
        $device = [
            'sign_in_key' => $this->signInKey($user),
            'ip_address' => $request->ip(),
            'user_agent' => Str::limit(Str::ascii((string) $request->userAgent()), 500, ''),
            'active_at' => now(),
            ...($isNew ? ['signed_in_at' => now()] : []),
        ];

        // One statement, as a page and its background requests may arrive at once; a failure is reported and never stops the page
        rescue(fn () => UserDevice::query()->upsert(
            [['user_id' => $user->getKey(), 'device_key' => $this->deviceKey($request), ...$device]],
            ['user_id', 'device_key'],
            array_keys($device),
        ));

        $this->keepDeviceId($request);
        $request->session()->put(self::RECORDED, ['at' => now()->getTimestamp(), 'ip' => $request->ip()]);
    }

    private function isRememberedHere(User $user, Request $request): bool
    {
        $guard = auth()->guard();
        if (! $guard instanceof SessionGuard) {
            return false;
        }

        $recaller = new Recaller((string) $request->cookies->get($guard->getRecallerName()));
        $remembered = $recaller->valid() ? $guard->getProvider()->retrieveByToken($recaller->id(), $recaller->token()) : null;

        return $remembered instanceof User && $remembered->is($user);
    }

    private function keepDeviceId(Request $request): void
    {
        Cookie::queue(Cookie::forever(self::COOKIE, $this->deviceId($request)));
    }

    private function signInKey(User $user): ?string
    {
        $token = (string) $user->getRememberToken();

        return $token === '' ? null : hash('sha256', $token);
    }

    private function deviceKey(Request $request): string
    {
        return hash('sha256', $this->deviceId($request));
    }

    private function deviceId(Request $request): string
    {
        $queued = Cookie::queued(self::COOKIE)?->getValue();
        $id = $queued ?: $request->cookie(self::COOKIE);

        return is_string($id) && preg_match('/^[0-9a-f]{64}$/', $id)
            ? $id
            : hash('sha256', self::COOKIE . ($this->encryptedRecaller($request) ?? $request->session()->getId()));
    }

    /** The same for requests arriving at once; decrypted, it would be the same on all devices of the account. */
    private function encryptedRecaller(Request $request): ?string
    {
        $guard = auth()->guard();
        $pattern = $guard instanceof SessionGuard ? '/(?:^|;\s*)' . preg_quote($guard->getRecallerName(), '/') . '=([^;]+)/' : null;

        return $pattern !== null && preg_match($pattern, (string) $request->headers->get('Cookie'), $match) ? $match[1] : null;
    }
}
