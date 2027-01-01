<?php

namespace InternetGuru\LaravelUser\Traits;

use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use InternetGuru\LaravelCommon\Support\EmailRule;
use InternetGuru\LaravelCommon\Support\Helpers;
use InternetGuru\LaravelCommon\Support\Throttle;
use InternetGuru\LaravelUser\Models\PinLogin as PinLoginModel;
use InternetGuru\LaravelUser\Notifications\PinLoginNotification;

trait PinLogin
{
    public const PIN_PREFIX = 'IG-';

    public function pinLoginRecord(): HasOne
    {
        return $this->hasOne(PinLoginModel::class);
    }

    /**
     * Issue a PIN for the given email address and send it out.
     *
     * A PIN that is still valid is kept: the sign-in form only leads to its
     * verification, and a resend mails the same PIN again.
     *
     * No user account is created here: a registration stays pending
     * (pin_logins.user_id is null) until the PIN proves the email is real.
     */
    public static function sendPinLogin(string $email, bool $register = false, bool $resend = false): RedirectResponse
    {
        $email = Str::lower($email);

        $refusal = User::newAccountRefusal($email, User::getByEmail($email));
        if ($refusal !== null) {
            return back()->withInput()->withErrors(['email' => $refusal]);
        }

        // No PIN would arrive, so nobody is sent to the page asking for it
        if (EmailRule::isBroken()) {
            return back()->withInput()->with('warning', __('ig-common::messages.mail.not_sent'));
        }

        session()->put(PinLoginModel::SESSION_KEY, $email);
        $pinLogin = PinLoginModel::where('email', $email)->first();
        $validPin = $pinLogin && $pinLogin->expires_at->isFuture();

        if ($validPin && ! $resend) {
            return redirect()->route('pin-login.verify');
        }

        // If PIN already exists and newer than 1 minute then throttle
        if ($pinLogin && $pinLogin->updated_at->diffInMinutes() < 1) {
            return redirect()->route('pin-login.verify')
                ->withErrors(__('ig-user::pin_login.wait'));
        }

        if (PinLoginModel::hasBudget('pin-login-email') && Throttle::exceeded('pin-login-email')) {
            return back()->withInput()->withErrors(__('ig-user::pin_login.limit'));
        }

        $emails = self::countPinLogin('emails', $email, 3600);
        if ($emails > PinLoginModel::MAX_EMAILS_PER_HOUR) {
            // Once an hour, so a flood of refused requests is one line
            if ($emails === PinLoginModel::MAX_EMAILS_PER_HOUR + 1) {
                logger()->warning('PIN login email limit reached', ['user_id' => User::getByEmail($email)?->id]);
            }

            return back()->withInput()->withErrors(__('ig-user::pin_login.email_limit'));
        }

        if ($validPin) {
            $pinLogin->touch();

            return self::notifyPinSent($pinLogin);
        }

        $userId = User::where('email', $email)->value('id');

        $attributes = [
            'user_id' => $userId,
            'pin' => self::generatePin(),
            'expires_at' => now()->addMinutes(PinLoginModel::LIFETIME_MINUTES),
        ];

        if (! $resend) {
            // Without an account behind the email the PIN can only lead to a registration
            $attributes['register'] = $register || ! $userId;
        }

        $pinLogin = PinLoginModel::updateOrCreate(['email' => $email], $attributes);
        // Only once the old PIN is replaced, so it never gets fresh tries
        RateLimiter::clear(self::pinLoginKey('tries', $email));

        return self::notifyPinSent($pinLogin);
    }

    private static function notifyPinSent(PinLoginModel $pinLogin): RedirectResponse
    {
        User::sendPinLoginNotification($pinLogin);
        // Only once sent, so a broken mailer spends nothing and a broken cache leaves no PIN unsent
        self::countSentPin($pinLogin->email);

        return redirect()->route('pin-login.verify')
            ->with('success', __('ig-user::pin_login.sent') . Helpers::getEmailClientLink());
    }

    public static function sendPinLoginNotification(PinLoginModel $pinLogin): void
    {
        $notification = new PinLoginNotification($pinLogin);
        $notification->locale(app()->getLocale());

        // Pending registrations have no user model to notify yet
        if ($pinLogin->user) {
            $pinLogin->user->notify($notification);

            return;
        }

        Notification::route('mail', $pinLogin->email)->notify($notification);
    }

    private static function generatePin(): string
    {
        $length = PinLoginModel::PIN_LENGTH;

        return str_pad((string) random_int(0, 10 ** $length - 1), $length, '0', STR_PAD_LEFT);
    }

    public static function formatPin(string $pin): string
    {
        return self::PIN_PREFIX . implode('-', str_split($pin, 4));
    }

    public static function pinLogin(string $pin, ?string $email = null): RedirectResponse
    {
        // Strip prefix and non-digits
        $pin = preg_replace('/[^0-9]/', '', $pin);

        // Counted before the check and from any connection, so parallel guesses cannot exceed the limit
        $tries = $email === null ? 0 : self::countPinLogin('tries', $email, PinLoginModel::LIFETIME_MINUTES * 60);

        // A PIN is valid only for the address it was sent to
        $pinLogin = $email === null || $tries > PinLoginModel::MAX_TRIES ? null : PinLoginModel::where('pin', $pin)
            ->where('email', Str::lower($email))
            ->where('expires_at', '>', now())
            ->first();

        if (! $pinLogin) {
            if ($email !== null && $tries <= PinLoginModel::MAX_TRIES) {
                self::countFailedPin($email);
            }
            logger()->warning('Invalid PIN login attempt', ['user_id' => User::getByEmail($email)?->id]);

            if ($email !== null && $tries >= PinLoginModel::MAX_TRIES) {
                self::cancelPin($email);

                return redirect()->route('pin-login.verify')
                    ->withErrors(__('ig-user::pin_login.canceled'));
            }

            return redirect()->route('pin-login.verify')
                ->withErrors(__('ig-user::pin_login.invalid'));
        }

        $user = $pinLogin->user;
        $register = $pinLogin->register;
        $pinEmail = $pinLogin->email;
        $pinLogin->delete();
        session()->forget(PinLoginModel::SESSION_KEY);

        // Again, as the PIN may come from before the refusal was turned on or the invitation revoked
        $refusal = User::newAccountRefusal($pinEmail, $user);
        if ($refusal !== null) {
            return redirect()->route('login')->withErrors($refusal);
        }

        // The identity is confirmed only now, so this is where the account is created
        if (! $user) {
            if (! $register) {
                return redirect()->route('login')
                    ->withErrors(__('ig-user::messages.login.notfound'));
            }

            $user = User::registerUser(User::nameFromEmail($pinEmail), $pinEmail);
            event(new Registered($user));
        }

        auth()->login($user, remember: true);
        User::authenticated($user);

        return User::successLoginRedirect($user);
    }

    // Only counts: PinLoginController answers a spent budget, so an email the application sends itself always goes out
    private static function countSentPin(string $email): void
    {
        if (PinLoginModel::hasBudget('pin-login-sent')) {
            Throttle::hit('pin-login-sent');
        }
        if (PinLoginModel::hasBudget('pin-login-sent-new') && User::getByEmail($email) === null) {
            Throttle::hit('pin-login-sent-new');
        }
    }

    // Only a try that could have hit a valid PIN is a guess; otherwise one visitor could spend the shared budget alone
    private static function countFailedPin(string $email): void
    {
        if (PinLoginModel::hasBudget('pin-login-failed')
            && PinLoginModel::where('email', Str::lower($email))->where('expires_at', '>', now())->exists()) {
            Throttle::hit('pin-login-failed');
        }
    }

    // Expired rather than deleted, so a pending registration can still ask for a new PIN
    private static function cancelPin(string $email): void
    {
        $canceled = PinLoginModel::where('email', Str::lower($email))
            ->where('expires_at', '>', now())
            ->toBase() // Keeps updated_at, so a new PIN can be requested right away
            ->update(['expires_at' => now()]);

        if ($canceled) {
            logger()->warning('PIN login canceled after too many tries', ['user_id' => User::getByEmail($email)?->id]);
        }
    }

    // Under a lock, because the file cache does not increment atomically
    private static function countPinLogin(string $counter, string $email, int $seconds): int
    {
        $key = self::pinLoginKey($counter, $email);

        return Cache::lock("$key:lock", 10)->block(5, fn (): int => RateLimiter::hit($key, $seconds));
    }

    // By the stored address: a database may match accent variants of it, which must share one counter
    private static function pinLoginKey(string $counter, string $email): string
    {
        $stored = User::getByEmail($email)->email
            ?? PinLoginModel::where('email', Str::lower($email))->value('email')
            ?? $email;

        return "pin-login-$counter:" . sha1(Str::lower($stored));
    }
}
