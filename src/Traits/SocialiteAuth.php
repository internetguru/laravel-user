<?php

namespace InternetGuru\LaravelUser\Traits;

use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InternetGuru\LaravelCommon\Support\SafeMode;
use InternetGuru\LaravelUser\Enums\Provider;
use InternetGuru\LaravelUser\Models\Socialite;
use InternetGuru\LaravelUser\Rules\PersonName;
use Laravel\Socialite\Two\User as SocialiteUser;

trait SocialiteAuth
{
    public function socialites(): HasMany
    {
        return $this->hasMany(Socialite::class);
    }

    /**
     * @param  Provider  $provider
     */
    public static function getBySocialiteProvider($provider, string $providerId): ?User
    {
        return Socialite::where('provider', $provider)
            ->where('provider_id', $providerId)
            ->first()
            ->user ?? null;
    }

    public static function getByEmail(?string $email): ?User
    {
        // User email may be missing if permission was declined by the user
        if (! $email) {
            return null;
        }

        return User::where('email', Str::lower($email))->first();
    }

    /**
     * Some providers do not share a usable name, so fall back to one made of the email.
     */
    public static function socialiteName(SocialiteUser $providerUser): string
    {
        $name = Str::squish((string) $providerUser->name);

        return PersonName::isValid($name) ? $name : User::nameFromEmail((string) $providerUser->email);
    }

    /**
     * @param  Provider  $provider
     */
    public static function socialiteLoginAndConnect($provider, SocialiteUser $providerUser): RedirectResponse
    {
        [$prevUrl, $backUrl] = User::getAuthSessions();

        // Try to find user by provider id first
        $user = User::getBySocialiteProvider($provider, $providerUser->id);
        $foundByProviderId = (bool) $user;

        // Then try to find user by email
        if (! $user) {
            $user = User::getByEmail($providerUser->email);
        }

        // If still not found, abort
        if (! $user) {
            Log::notice('User not found', ['provider' => $provider->value, 'provider_id' => $providerUser->id]);

            return redirect()->to($backUrl)->withErrors(__('ig-user::messages.identity.notfound', ['email' => e($providerUser->email)]));
        }

        $refusal = $foundByProviderId ? null : User::newAccountRefusal((string) $providerUser->email, $user);
        if ($refusal !== null) {
            return redirect()->to($backUrl)->withErrors($refusal);
        }

        auth()->login($user, remember: ! SafeMode::active());
        User::authenticated($user);

        // Connect socialite if not connected yet; in safe mode the next sign-in does
        if (! $foundByProviderId && ! SafeMode::active()) {
            User::socialiteConnect($provider, $providerUser);
        }

        return User::successLoginRedirect($user);
    }

    /**
     * @param  Provider  $provider
     */
    public static function socialiteConnect($provider, SocialiteUser $providerUser): RedirectResponse
    {
        /** @var User $authUser */
        $authUser = auth()->user();
        $user = User::getBySocialiteProvider($provider, $providerUser->id);

        if ($user) {
            // transfer
            $user->socialites()
                ->where('provider', $provider)
                ->firstOrFail()
                ->update(['user_id' => auth()->id()]);
        } else {
            // connect
            $socialite = new Socialite([
                'provider' => $provider,
                'provider_id' => $providerUser->id,
                'name' => User::socialiteName($providerUser),
                'email' => $providerUser->email,
            ]);
            $authUser
                ->socialites()
                ->save($socialite);
        }

        $authUser->associationHistories()->create([
            'column_name' => 'socialite',
            'column_prev_value' => 'disconnected:' . $provider->value,
            'author_id' => auth()->id(),
        ]);

        return redirect()->to(route('users.show', ['user' => $authUser]))->with('success', __('ig-user::messages.connect.success'));
    }

    /**
     * @param  Provider  $provider
     */
    public static function socialiteRegister($provider, SocialiteUser $providerUser): RedirectResponse
    {
        [$prevUrl, $backUrl] = User::getAuthSessions();

        // Identity already registered, log the user in instead
        if (User::getBySocialiteProvider($provider, $providerUser->id)) {
            return User::socialiteLoginAndConnect($provider, $providerUser);
        }

        if (! $providerUser->email) {
            // Email is required for registration
            return redirect()->to($backUrl)->withErrors(__('ig-user::messages.register.noemail'));
        }

        // Check by email including automatic accounts
        $userByEmail = User::getByEmail($providerUser->email);

        $refusal = User::newAccountRefusal($providerUser->email, $userByEmail);
        if ($refusal !== null) {
            return redirect()->to($backUrl)->withErrors($refusal);
        }

        if ($userByEmail) {
            if (! $userByEmail->isAutomatic()) {
                // Email already registered, log the user in and connect the identity
                return User::socialiteLoginAndConnect($provider, $providerUser);
            }

            // Rewrite created_by and continue registration
            $userByEmail->update([
                'created_by' => null,
                'name' => User::socialiteName($providerUser),
            ]);
            $user = $userByEmail;
        } else {
            $user = User::registerUser(User::socialiteName($providerUser), $providerUser->email);
            event(new Registered($user));
        }

        $socialite = new Socialite([
            'provider' => $provider,
            'provider_id' => $providerUser->id,
            'name' => User::socialiteName($providerUser),
        ]);
        $user->socialites()->save($socialite);

        auth()->login($user, remember: ! SafeMode::active());
        User::authenticated($user);

        $user->associationHistories()->create([
            'column_name' => 'socialite',
            'column_prev_value' => 'disconnected:' . $provider->value,
            'author_id' => auth()->id(),
        ]);

        return User::successLoginRedirect($user);
    }

    /**
     * @param  Provider  $provider
     */
    public function socialiteDisconnect($provider): RedirectResponse
    {
        /** @var User $authUser */
        $authUser = auth()->user();

        // Allow disconnect with leaving the user without any socialite
        $this->socialites()
            ->where('provider', $provider)
            ->firstOrFail()
            ->delete();

        $authUser->associationHistories()->create([
            'column_name' => 'socialite',
            'column_prev_value' => 'connected:' . $provider->value,
            'author_id' => auth()->id(),
        ]);

        return back()->with('success', __('ig-user::messages.disconnect.success'));
    }
}
