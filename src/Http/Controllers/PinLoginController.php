<?php

namespace InternetGuru\LaravelUser\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InternetGuru\LaravelCommon\Support\SafeMode;
use InternetGuru\LaravelCommon\Support\Throttle;
use InternetGuru\LaravelRecaptchaV3\RecaptchaV3;
use InternetGuru\LaravelUser\Enums\Provider;
use InternetGuru\LaravelUser\Models\PinLogin as PinLoginModel;

class PinLoginController extends Controller
{
    private const STRICTER_SCORE_STEP = 0.2;

    // Google rarely gives a person more
    private const STRICTEST_SCORE = 0.9;

    private const SAFE_SCORE = 0.7;

    /**
     * Send PIN to the user based on the form email input
     */
    public function handleSendForm(Request $request): RedirectResponse
    {
        $resend = $request->boolean('resend');

        if ($resend) {
            if (! session()->has(PinLoginModel::SESSION_KEY)) {
                return redirect()->route('login');
            }
            $request->merge(['email' => session(PinLoginModel::SESSION_KEY)]);
        }

        $strict = PinLoginModel::hasBudget('pin-login-sent') && Throttle::isSpent('pin-login-sent', $request);

        $request->validate([
            'g-recaptcha-response' => [Rule::requiredIf(fn () => app(RecaptchaV3::class)->isEnabled()), $this->pinSendRecaptchaRule($strict)],
            'email' => 'required|email:rfc,strict|max:255',
        ], [
            'g-recaptcha-response.required' => __('recaptchav3::messages.not-loaded'),
            ...($strict ? ['g-recaptcha-response.recaptchav3' => $this->sentLimitMessage()] : []),
        ]);

        $register = filter_var($request->input('register'), FILTER_VALIDATE_BOOLEAN);

        if (! $resend) {
            User::setAuthSessions($request);
        }

        $email = $request->input('email');

        // Before the lookup, as its answer tells whether the email has an account
        if (! $resend && PinLoginModel::hasBudget('pin-login-lookup') && Throttle::exceeded('pin-login-lookup', $request)) {
            return back()->withInput()->withErrors(__('ig-user::pin_login.limit'));
        }

        try {
            $known = User::where('email', $email)->exists()
                || PinLoginModel::where('email', $email)->exists();

            if (! $known && ! $register) {
                return back()->withInput()->withErrors(['email' => __('ig-user::messages.login.notfound')]);
            }

            if ($this->refusesPinForNewAccount($request, $email, $resend)) {
                return back()->withInput()->withErrors($this->sentLimitMessage());
            }

            // The account itself is created only once the PIN is verified
            return User::sendPinLogin($email, register: $register, resend: $resend);
        } catch (\Exception $e) {
            report($e);

            return back()->withInput()->withErrors(__('ig-user::messages.unexpected'));
        }
    }

    public function showPinVerify(): View|RedirectResponse
    {
        if (! session()->has(PinLoginModel::SESSION_KEY)) {
            return redirect()->route('login');
        }

        return view('ig-common::layouts.base', [
            'view' => 'pin-verify',
            'prefix' => 'ig-user::',
        ]);
    }

    /**
     * Handle PIN verification submission
     */
    public function handlePinVerify(Request $request): RedirectResponse
    {
        $request->validate([
            'pin' => 'required|string|size:' . PinLoginModel::PIN_LENGTH,
            ...$this->pinVerifyRecaptchaRules($request),
        ], [
            'g-recaptcha-response.required' => __('recaptchav3::messages.not-loaded'),
        ]);

        $email = session(PinLoginModel::SESSION_KEY);
        if (! is_string($email)) {
            return redirect()->route('login');
        }

        try {
            return User::pinLogin($request->input('pin'), $email);
        } catch (\Exception $e) {
            report($e);

            return back()->withErrors(__('ig-user::messages.unexpected'));
        }
    }

    private function pinSendRecaptchaRule(bool $strict): string
    {
        if (! $strict) {
            return $this->recaptchaRule('pin_login_form');
        }

        $score = min(self::STRICTEST_SCORE, round((float) config('recaptchav3.score') + self::STRICTER_SCORE_STEP, 2));

        return "recaptchav3:pin_login_form,$score";
    }

    // Asks for a score of its own in safe mode, as the higher one of other forms could lock people out
    private function recaptchaRule(string $action): string
    {
        return "recaptchav3:$action" . (SafeMode::active() ? ',' . self::SAFE_SCORE : '');
    }

    // People with an account are not refused by this budget, or one visitor could lock everyone out
    private function refusesPinForNewAccount(Request $request, string $email, bool $resend): bool
    {
        if (! PinLoginModel::hasBudget('pin-login-sent-new')
            || ! Throttle::isSpent('pin-login-sent-new', $request)
            || User::getByEmail($email) !== null) {
            return false;
        }

        // A PIN that is still valid is not sent again, only asked for
        return $resend || ! PinLoginModel::where('email', Str::lower($email))->where('expires_at', '>', now())->exists();
    }

    private function sentLimitMessage(): string
    {
        $providers = array_map(fn (Provider $provider): string => ucfirst($provider->value), User::providers()::enabledCases());

        return $providers === []
            ? __('ig-user::pin_login.sent_limit')
            : __('ig-user::pin_login.sent_limit_providers', ['providers' => implode(', ', $providers)]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function pinVerifyRecaptchaRules(Request $request): array
    {
        $isGuessed = PinLoginModel::hasBudget('pin-login-failed') && Throttle::isSpent('pin-login-failed', $request);
        if (! $isGuessed && ! SafeMode::active()) {
            return [];
        }

        return ['g-recaptcha-response' => [
            Rule::requiredIf(fn () => app(RecaptchaV3::class)->isEnabled()),
            $this->recaptchaRule('pin_login_verify_submit'),
        ]];
    }
}
