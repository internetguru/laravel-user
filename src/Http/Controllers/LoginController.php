<?php

namespace InternetGuru\LaravelUser\Http\Controllers;

use App\Models\User;
use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\View\View;
use InternetGuru\LaravelUser\Support\DeviceSignIns;

class LoginController extends Controller
{
    /**
     * @return View
     */
    public function showLogin(Request $request)
    {
        if (config('app.demo')) {
            $users = User::getDemoUsers();

            return view('ig-common::layouts.base', [
                'view' => 'login-demo',
                'prefix' => 'ig-user::',
                'props' => compact('users'),
            ]);
        }

        return view('ig-common::layouts.base', ['view' => 'login', 'prefix' => 'ig-user::']);
    }

    /**
     * @return RedirectResponse
     */
    public function authenticate(Request $request)
    {
        abort_unless(config('app.demo'), 404);

        User::setAuthSessions($request);

        return $this->demoAuthenticate($request);
    }

    /**
     * @return RedirectResponse
     */
    public function logout(Request $request, DeviceSignIns $signIns)
    {
        $guard = auth()->guard();
        /** @var Authenticatable|null $user */
        $user = $guard->user();

        if ($user instanceof User && DeviceSignIns::enabled()) {
            $signIns->forget($user, $request);
        }

        if ($guard instanceof SessionGuard) {
            $guard->logoutCurrentDevice();
        } else {
            auth()->logout();
        }

        $lang = session('locale');
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $request->session()->put('locale', $lang);

        return redirect('/');
    }

    /**
     * @return RedirectResponse
     */
    protected function demoAuthenticate(Request $request)
    {
        $credentials = $request->validate([
            'email' => 'required|string|exists:users',
        ]);
        $user = User::where('email', $credentials['email'])->firstOrFail();
        $lang = app()->getLocale();
        auth()->login($user, remember: true);
        User::authenticated($user);

        // $request->session()->regenerate(); // reason?

        return User::successLoginRedirect($user, $lang);
    }
}
