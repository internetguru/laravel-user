<?php

namespace InternetGuru\LaravelUser\Http\Controllers;

use App\Models\User;
use Illuminate\Auth\SessionGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\View\View;
use InternetGuru\LaravelCommon\Support\SafeMode;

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
    public function logout(Request $request)
    {
        $guard = auth()->guard();

        // A demo account is shared, so signing out here must not end its remembered sign-ins elsewhere
        if (config('app.demo') && $guard instanceof SessionGuard) {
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
        auth()->login($user, remember: ! SafeMode::active());
        User::authenticated($user);

        // $request->session()->regenerate(); // reason?

        return User::successLoginRedirect($user, $lang);
    }
}
