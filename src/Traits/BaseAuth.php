<?php

namespace InternetGuru\LaravelUser\Traits;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use InternetGuru\LaravelUser\Enums\Role;
use InternetGuru\LaravelUser\Models\User as UserModel;
use InternetGuru\LaravelUser\Rules\PersonName;

trait BaseAuth
{
    public const MANAGER_LEVEL = 40;

    /**
     * @return class-string<Role>
     */
    public static function roles(): string
    {
        return Role::class;
    }

    public static function managerExists(): bool
    {
        return static::where('role', static::roles()::MANAGER)->exists();
    }

    public static function getPreviousUrl(): string
    {
        $prev = session('prevPage') ?? url()->previous();

        return $prev === url() ? url()->previous() : $prev;
    }

    public static function setAuthSessions(Request $request): void
    {
        session([
            'auth_prev' => $request->input('prev_url', null),
            'auth_back' => url()->previous(),
        ]);
    }

    /**
     * @return array{0: string|null, 1: string}
     */
    public static function getAuthSessions(): array
    {
        return [
            session('auth_prev', null),
            session('auth_back', '/'),
        ];
    }

    public static function authenticated(User|UserModel $user): void
    {
        $user->logged_at = now();
        $user->save();
    }

    public static function successLoginRedirect(User|UserModel $user, ?string $lang = null): RedirectResponse
    {
        [$prevUrl, $backUrl] = User::getAuthSessions();
        $intended = session()->pull('url.intended');
        // Prefer Laravel's own intended URL: it is only set when a protected route
        // actually redirected the guest here, so it can't be stale like prevPage/prev_url.
        $to = collect([$intended, $prevUrl, $backUrl])
            ->first(fn (?string $url) => $url !== null && static::isLoginRedirectTarget($url)) ?? '/';

        if ($lang) {
            $to .= (str_contains($to, '?') ? '&' : '?') . "lang=$lang";
        }

        return redirect()->to($to)->with('success', __('ig-user::messages.login.success', ['name' => $user->name], $lang));
    }

    protected static function isLoginRedirectTarget(string $url): bool
    {
        // A login-related URL would send the user back through the guest middleware, losing the flash message
        $authUrls = [route('login'), route('register'), url('/pin-login'), url('/socialite')];
        foreach ($authUrls as $authUrl) {
            if (str_starts_with($url, $authUrl)) {
                return false;
            }
        }

        // A file the browser fetched in the background, such as the web app manifest, is no page to land on
        $path = (string) parse_url($url, PHP_URL_PATH);

        return ! preg_match('/\.(?!html?$)[a-z0-9]+$/i', $path);
    }

    public static function nameFromEmail(string $email): string
    {
        return PersonName::fromEmail($email);
    }

    public static function registerUser(string $name, string $email): User
    {
        return User::factory()->create([
            'name' => $name,
            'email' => $email,
            'role' => static::roles()::cases()[0],
            'lang' => app()->getLocale(),
            'phone' => null,
        ]);
    }
}
