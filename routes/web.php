<?php

use Illuminate\Support\Facades\Route;
use InternetGuru\LaravelUser\Http\Controllers\LoginController;
use InternetGuru\LaravelUser\Http\Controllers\PinLoginController;
use InternetGuru\LaravelUser\Http\Controllers\RoleListController;
use InternetGuru\LaravelUser\Http\Controllers\SocialiteAuthController;
use InternetGuru\LaravelUser\Http\Controllers\UserController;
use InternetGuru\LaravelUser\Http\Middleware\EnsureLoginEnabled;
use InternetGuru\LaravelUser\Http\Middleware\PauseInSafeMode;

Route::controller(LoginController::class)
    ->middleware('web')
    ->group(function () {
        Route::get('/login', 'showLogin')
            ->middleware(['guest', EnsureLoginEnabled::class])
            ->name('login');

        Route::get('/register', fn () => redirect()->route('login', request()->query()))
            ->middleware(['guest', EnsureLoginEnabled::class])
            ->name('register');

        Route::get('/pin-login', fn () => redirect()->route('login', request()->query()))
            ->middleware(['guest', EnsureLoginEnabled::class])
            ->name('pin-login');

        Route::post('/login', 'authenticate')
            ->middleware(['guest', EnsureLoginEnabled::class])
            ->name('login.authenticate');

        Route::get('/logout', 'logout')
            ->name('logout');
    });

Route::controller(UserController::class)
    ->prefix('users')
    ->middleware(['web', 'auth'])
    ->group(function () {
        Route::get('/', 'index')
            ->middleware('can:view-any,App\Models\User')
            ->name('users.index');

        Route::get('/{user}', 'show')
            ->middleware('can:view,user')
            ->name('users.show');

        Route::post('/{user}', 'update') // check on controller level based on attribute sent
            ->middleware(PauseInSafeMode::class)
            ->name('users.update');

        // Not paused in safe mode: that is when somebody may need it
        Route::post('/{user}/sign-out-others', 'signOutOthers')
            ->name('users.sign-out-others');

        Route::post('/{user}/sign-out-everywhere', 'signOutEverywhere')
            ->name('users.sign-out-everywhere');

        // check on controller level: the merge ability takes two subjects, which the
        // can: middleware cannot express (it only passes the route-bound model)
        Route::get('/{user}/merge-candidates', 'mergeCandidates')
            ->name('users.merge-candidates');

        Route::post('/{user}/merge', 'merge')
            ->middleware(PauseInSafeMode::class)
            ->name('users.merge');

        Route::post('/{user}/unmerge', 'unmerge')
            ->middleware(PauseInSafeMode::class)
            ->name('users.unmerge');

        Route::post('/{user}/disable', 'disable')
            ->middleware('can:enable-disable,user')
            ->name('users.disable');

        Route::post('/{user}/enable', 'enable')
            ->middleware('can:enable-disable,user')
            ->name('users.enable');
    });

Route::get('/roles', [RoleListController::class, 'index'])
    ->middleware(['web', 'auth', 'can:viewRoleList,App\\Models\\User'])
    ->name('role-list');

Route::controller(PinLoginController::class)
    ->prefix('pin-login')
    ->middleware(['web', 'guest', EnsureLoginEnabled::class])
    ->group(function () {

        Route::post('/send', 'handleSendForm')
            ->name('pin-login.form');

        Route::get('/verify', 'showPinVerify')
            ->name('pin-login.verify');

        Route::post('/verify', 'handlePinVerify')
            ->middleware('throttle:pin-login-verify')
            ->name('pin-login.verify.submit');

    });

Route::controller(SocialiteAuthController::class)
    ->prefix('socialite')
    ->middleware(['web', EnsureLoginEnabled::class])
    ->group(function () {

        Route::get('/{provider}/{action}', 'handleProviderAction')
            ->name('socialite.action');

        Route::get('/{provider}/{action}/callback', 'handleProviderCallback')
            ->name('socialite.callback');

    });
