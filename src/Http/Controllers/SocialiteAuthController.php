<?php

namespace InternetGuru\LaravelUser\Http\Controllers;

use App\Models\User;
use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use InternetGuru\LaravelUser\Enums\ProviderAction;
use InternetGuru\LaravelUser\Exceptions\AuthCheckException;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Laravel\Socialite\Two\User as SocialiteUser;
use ValueError;

class SocialiteAuthController extends Controller
{
    private const STATE_SESSION_KEY = 'ig-user.socialite_state';

    private const STATE_LENGTH = 40;

    /** Kept until used, so that sign-ins started in two tabs do not cancel each other. */
    private function issueState(): string
    {
        return session()->remember(self::STATE_SESSION_KEY, fn (): string => Str::random(self::STATE_LENGTH));
    }

    /** Whether this browser started the sign-in it returns from; otherwise a forged link did. */
    private function redeemState(): bool
    {
        $expected = session(self::STATE_SESSION_KEY);
        // The gateway passes on the bare key, a provider returning straight here the whole address
        $given = Str::afterLast(urldecode((string) request()->query('state')), 'state=');
        if (! is_string($expected) || ! hash_equals($expected, $given)) {
            return false;
        }
        session()->forget(self::STATE_SESSION_KEY);

        return true;
    }

    private function loginRequired(): void
    {
        if (! auth()->check()) {
            throw new AuthCheckException(__('ig-user::messages.login.required'));
        }
    }

    private function loginForbidden(): void
    {
        if (auth()->check()) {
            throw new AuthCheckException(__('ig-user::messages.login.forbidden'));
        }
    }

    /**
     * Handle supported Socialite provider actions
     */
    public function handleProviderAction(string $provider, string $action, Request $request): RedirectResponse
    {
        try {
            $provider = User::providers()::from($provider);
            $action = ProviderAction::from($action);
        } catch (ValueError $e) {
            abort(404);
        }

        try {
            switch ($action) {
                case ProviderAction::DISCONNECT:
                    $this->loginRequired();

                    /** @var User $user */
                    $user = auth()->user();

                    return $user->socialiteDisconnect($provider);
                case ProviderAction::LOGIN:
                case ProviderAction::REGISTER:
                    $this->loginForbidden();

                    break;
                case ProviderAction::CONNECT:
                    $this->loginRequired();

                    break;
                default:
                    // should not happen
                    abort(404);
            }

            User::setAuthSessions($request);

            // redirect to the OAuth provider with callback url in state
            $baseUrl = URL::to("/socialite/$provider->value/$action->value/callback");
            $encodedBaseUrl = urlencode($baseUrl . '?state=' . $this->issueState());

            /** @var AbstractProvider $driver */
            $driver = Socialite::driver($provider->value);

            return $driver->with(['state' => $encodedBaseUrl])->redirect();
        } catch (AuthCheckException $e) {
            return back()->withErrors($e->getMessage());
        } catch (Exception $e) {
            report($e);

            return back()->withErrors(__('ig-user::messages.unexpected'));
        }
    }

    /**
     * Handle the OAuth provider callback
     */
    public function handleProviderCallback(string $provider, string $action): RedirectResponse
    {

        try {
            $provider = User::providers()::from($provider);
            $action = ProviderAction::from($action);
        } catch (ValueError $e) {
            abort(404);
        }

        if (! $this->redeemState()) {
            Log::notice('OAuth callback without a matching state', ['provider' => $provider->value]);
            [, $backUrl] = User::getAuthSessions();

            return redirect()->to($backUrl)->withErrors(__('ig-user::auth.error'));
        }

        try {
            /** @var AbstractProvider $driver */
            $driver = Socialite::driver($provider->value);
            /** @var SocialiteUser $providerUser */
            $providerUser = $driver->stateless()->user();
        } catch (Exception $e) {
            // Usually the person cancelled at the provider, so this is not reported as an error
            Log::notice('OAuth callback failed', ['provider' => $provider->value, 'exception' => $e::class]);
            [, $backUrl] = User::getAuthSessions();

            return redirect()->to($backUrl)->withErrors(__('ig-user::auth.error'));
        }

        try {
            switch ($action) {
                case ProviderAction::LOGIN:
                    $this->loginForbidden();

                    return User::socialiteLoginAndConnect($provider, $providerUser);
                case ProviderAction::CONNECT:
                    $this->loginRequired();

                    return User::socialiteConnect($provider, $providerUser);
                case ProviderAction::REGISTER:
                    $this->loginForbidden();

                    return User::socialiteRegister($provider, $providerUser);
                default:
                    // should not happen
                    abort(404);
            }
        } catch (AuthCheckException $e) {
            [, $backUrl] = User::getAuthSessions();

            return redirect()->to($backUrl)->withErrors($e->getMessage());
        } catch (Exception $e) {
            report($e);
            [, $backUrl] = User::getAuthSessions();

            return redirect()->to($backUrl)->withErrors(__('ig-user::messages.unexpected'));
        }
    }
}
