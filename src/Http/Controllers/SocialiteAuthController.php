<?php

namespace InternetGuru\LaravelUser\Http\Controllers;

use App\Models\User;
use BackedEnum;
use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use InternetGuru\LaravelCommon\Support\SafeMode;
use InternetGuru\LaravelUser\Enums\ProviderAction;
use InternetGuru\LaravelUser\Exceptions\AuthCheckException;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Laravel\Socialite\Two\User as SocialiteUser;
use ValueError;

class SocialiteAuthController extends Controller
{
    private const STATES_SESSION_KEY = 'ig-user.socialite_states';

    private const STATE_LENGTH = 40;

    private const STATE_SECONDS = 1800;

    private const STATES_KEPT = 10;

    /** Each start has a key of its own, so that sign-ins in several tabs do not cancel each other. */
    private function issueState(BackedEnum $provider, ProviderAction $action): string
    {
        $key = Str::random(self::STATE_LENGTH);
        $states = [...$this->states(), $key => [
            'provider' => $provider->value,
            'action' => $action->value,
            'issued_at' => (int) now()->timestamp,
        ]];
        session([self::STATES_SESSION_KEY => array_slice($states, -self::STATES_KEPT, preserve_keys: true)]);

        return $key;
    }

    /** Whether this browser started the sign-in it returns from; otherwise a forged link did. */
    private function redeemState(BackedEnum $provider, ProviderAction $action): bool
    {
        $state = request()->query('state');
        // The gateway passes on the bare key, a provider returning straight here the whole address
        $key = is_string($state) ? Str::afterLast(urldecode($state), 'state=') : '';
        $states = $this->states();
        $entry = $states[$key] ?? null;
        if ($entry === null || $entry['provider'] !== $provider->value || $entry['action'] !== $action->value) {
            return false;
        }
        unset($states[$key]);
        session([self::STATES_SESSION_KEY => $states]);

        return $entry['issued_at'] > (int) now()->timestamp - self::STATE_SECONDS;
    }

    /** @return array<string, array{provider: string, action: string, issued_at: int}> */
    private function states(): array
    {
        return session(self::STATES_SESSION_KEY, []);
    }

    private function loginRequired(): void
    {
        if (! auth()->check()) {
            throw new AuthCheckException(__('ig-user::messages.login.required'));
        }
    }

    // Signing in with a provider stays possible, only the links of an account do not change
    private function linkingAllowed(): void
    {
        if (SafeMode::active()) {
            throw new AuthCheckException(__('ig-user::messages.safe-mode.paused'));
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
                    $this->linkingAllowed();

                    /** @var User $user */
                    $user = auth()->user();

                    return $user->socialiteDisconnect($provider);
                case ProviderAction::LOGIN:
                case ProviderAction::REGISTER:
                    $this->loginForbidden();

                    break;
                case ProviderAction::CONNECT:
                    $this->loginRequired();
                    $this->linkingAllowed();

                    break;
                default:
                    // should not happen
                    abort(404);
            }

            User::setAuthSessions($request);

            // redirect to the OAuth provider with callback url in state
            $baseUrl = URL::to("/socialite/$provider->value/$action->value/callback");
            $encodedBaseUrl = urlencode($baseUrl . '?state=' . $this->issueState($provider, $action));

            /** @var AbstractProvider $driver */
            $driver = Socialite::driver($provider->value);

            return $driver->with(['state' => $encodedBaseUrl])->redirect();
        } catch (AuthCheckException $e) {
            return back()->withErrors(e($e->getMessage()));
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

        if (! $this->redeemState($provider, $action)) {
            Log::notice('OAuth callback without a matching state', ['provider' => $provider->value]);

            // Not the page the person came from, which may be the one that forged the link
            return redirect()->to('/')->withErrors(__('ig-user::auth.error'));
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
                    $this->linkingAllowed();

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

            return redirect()->to($backUrl)->withErrors(e($e->getMessage()));
        } catch (Exception $e) {
            report($e);
            [, $backUrl] = User::getAuthSessions();

            return redirect()->to($backUrl)->withErrors(__('ig-user::messages.unexpected'));
        }
    }
}
