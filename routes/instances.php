<?php

use Illuminate\Support\Facades\Route;
use InternetGuru\LaravelUser\Http\Controllers\InstanceInvitationController;
use InternetGuru\LaravelUser\Http\Controllers\InstanceMemberController;
use InternetGuru\LaravelUser\Http\Controllers\InstanceRequestController;
use InternetGuru\LaravelUser\Http\Middleware\PauseInSafeMode;

// Each throttle names its own counter; unnamed ones count a user or an address together across all routes
Route::prefix('instances/{instanceType}/{instanceKey}')
    ->middleware(['web', 'auth'])
    ->group(function () {
        Route::controller(InstanceMemberController::class)->group(function () {
            Route::get('/members', 'index')
                ->name('instances.members.index');

            Route::post('/members/{membership}', 'update')
                ->middleware(PauseInSafeMode::class)
                ->name('instances.members.update');

            Route::post('/members/{membership}/remove', 'remove')
                ->name('instances.members.remove');
        });

        Route::controller(InstanceInvitationController::class)->group(function () {
            Route::post('/invitations', 'store')
                ->middleware([PauseInSafeMode::class, 'throttle:20,60,instance-invitations'])
                ->name('instances.invitations.store');

            Route::post('/invitations/{invitation}/revoke', 'revoke')
                ->name('instances.invitations.revoke');
        });

        Route::controller(InstanceRequestController::class)->group(function () {
            Route::post('/requests', 'store')
                ->middleware([PauseInSafeMode::class, 'throttle:5,60,instance-requests'])
                ->name('instances.requests.store');

            Route::post('/requests/{joinRequest}/approve', 'approve')
                ->middleware(PauseInSafeMode::class)
                ->name('instances.requests.approve');

            Route::post('/requests/{joinRequest}/decline', 'decline')
                ->name('instances.requests.decline');
        });
    });
