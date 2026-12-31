<?php

namespace InternetGuru\LaravelUser\Traits;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use InternetGuru\LaravelCommon\Support\SafeMode;
use InternetGuru\LaravelUser\Enums\Role;
use InternetGuru\LaravelUser\Models\User as UserModel;
use InternetGuru\LaravelUser\Models\UserInstanceInvitation;
use InternetGuru\LaravelUser\Rules\PermanentEmail;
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
        return static::ownUrl(session('prevPage')) ?? static::ownUrl(url()->previous()) ?? '/';
    }

    /**
     * The address when it leads to this site, else null: the previous page comes from the request (`prev_url`,
     * `Referer`), so a link from elsewhere could otherwise send people away right after they sign in.
     */
    public static function ownUrl(mixed $url, ?Request $request = null): ?string
    {
        // Browsers drop control characters and read a backslash as a slash, which would hide another site
        if (! is_string($url) || preg_match('/[\x00-\x20\x7F\\\\]/', $url) === 1) {
            return null;
        }
        // Either scheme, as behind a proxy the application may not know that its visitors use https
        $host = preg_quote(($request ?? request())->getHttpHost(), '~');
        if (preg_match("~^(?:https?://$host(?:[/?#]|$)|/(?!/))~iD", $url) !== 1) {
            return null;
        }

        // Never valid in an address, and what would make it a script or markup in a view of the application's own
        return strtr($url, ['`' => '%60', '{' => '%7B', '}' => '%7D', '"' => '%22', "'" => '%27', '<' => '%3C', '>' => '%3E']);
    }

    public static function setAuthSessions(Request $request): void
    {
        session([
            'auth_prev' => static::ownUrl($request->input('prev_url'), $request),
            'auth_back' => static::ownUrl(url()->previous(), $request) ?? '/',
        ]);
    }

    /**
     * @return array{0: string|null, 1: string}
     */
    public static function getAuthSessions(): array
    {
        return [
            static::ownUrl(session('auth_prev')),
            static::ownUrl(session('auth_back')) ?? '/',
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
        $to = $intended ?? $prevUrl ?? $backUrl;

        // Avoid redirecting to login-related URLs (guest middleware would redirect again, losing flash data)
        $authUrls = [route('login'), route('register'), url('/pin-login'), url('/socialite')];
        foreach ($authUrls as $authUrl) {
            if (str_starts_with(strtolower(url()->to($to)), strtolower($authUrl))) {
                $to = $intended ?? '/';

                break;
            }
        }

        if ($lang) {
            $to .= (str_contains($to, '?') ? '&' : '?') . "lang=$lang";
        }

        return redirect()->to($to)->with('success', __('ig-user::messages.login.success', ['name' => e($user->name)], $lang));
    }

    public static function nameFromEmail(string $email): string
    {
        return PersonName::fromEmail($email);
    }

    /** An automatic account nobody has signed in to yet counts as new; whom a manager invited is let in. */
    public static function refusesNewAccount(string $email, ?User $user): bool
    {
        return static::newAccountRefusal($email, $user) !== null;
    }

    /** Why the email may not open an account, or null when it may. */
    public static function newAccountRefusal(string $email, ?User $user): ?string
    {
        if ($user && ! $user->isAutomatic()) {
            return null;
        }
        // Invitations are paused too, so they open no account either
        if (SafeMode::active()) {
            return (string) __('ig-user::messages.register.safe-mode');
        }

        $isRefused = config('ig-user.refuse_temporary_emails')
            && PermanentEmail::isTemporary($email)
            && ! UserInstanceInvitation::query()->pending()->where('email', Str::lower($email))->exists();

        return $isRefused ? (string) __('ig-user::messages.register.temporary') : null;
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
