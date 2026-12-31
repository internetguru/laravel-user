<?php

use Illuminate\Support\Facades\Route;
use InternetGuru\LaravelUser\Http\Controllers\ApplicationInvitationController;
use InternetGuru\LaravelUser\Http\Controllers\ApplicationRequestController;
use InternetGuru\LaravelUser\Http\Controllers\InstanceInvitationController;
use InternetGuru\LaravelUser\Http\Middleware\PauseInSafeMode;
use InternetGuru\LaravelUser\Support\Application;

// Each throttle names its own counter; unnamed ones count a user or an address together across all routes
Route::controller(ApplicationInvitationController::class)
    ->prefix('user-invitations')
    ->middleware(['web', 'auth', 'can:view-any,App\Models\User'])
    ->group(function () {
        Route::post('/', 'store')
            ->middleware([PauseInSafeMode::class, 'throttle:20,60,application-invitations'])
            ->name('users.invitations.store');

        Route::post('/{invitation}/revoke', 'revoke')
            ->name('users.invitations.revoke');
    });

if (Application::requestsEnabled()) {
    Route::controller(ApplicationRequestController::class)
        ->prefix('role-requests')
        ->middleware(['web', 'auth'])
        ->group(function () {
            Route::post('/', 'store')
                ->middleware([PauseInSafeMode::class, 'throttle:5,60,role-requests'])
                ->name('users.requests.store');

            Route::post('/{roleRequest}/approve', 'approve')
                ->middleware(['can:view-any,App\Models\User', PauseInSafeMode::class])
                ->name('users.requests.approve');

            Route::post('/{roleRequest}/decline', 'decline')
                ->middleware('can:view-any,App\Models\User')
                ->name('users.requests.decline');
        });
}

// The link of an invitation, into an instance or into the whole application
Route::controller(InstanceInvitationController::class)
    ->prefix('instance-invitation')
    ->middleware('web')
    ->group(function () {
        // Only previews: a mail scanner or a link preview opening it uses nothing up
        Route::get('/', 'show')
            ->middleware('throttle:30,1,instance-invitation')
            ->name('instances.invitation.show');

        Route::post('/', 'accept')
            ->middleware(['auth', PauseInSafeMode::class, 'throttle:10,1,instance-invitation-accept'])
            ->name('instances.invitation.accept');
    });
