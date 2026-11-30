<?php

use Illuminate\Support\Facades\Route;
use InternetGuru\LaravelUser\Http\Controllers\InstanceInvitationController;
use InternetGuru\LaravelUser\Http\Controllers\InstanceMemberController;
use InternetGuru\LaravelUser\Http\Controllers\InstanceRequestController;

// Registered only while ig-user.instances is on. The instance is named by its alias from
// ig-user.instance_models and its route key; who may do what is checked in the controllers,
// which know the instance.
//
// Each throttle names its own counter: without a name every throttled route counts one user or
// one address together, and opening invitations would use up the attempts at a sign-in PIN.
Route::prefix('instances/{instanceType}/{instanceKey}')
    ->middleware(['web', 'auth'])
    ->group(function () {
        Route::controller(InstanceMemberController::class)->group(function () {
            Route::get('/members', 'index')
                ->name('instances.members.index');

            Route::post('/members/{membership}', 'update')
                ->name('instances.members.update');

            Route::post('/members/{membership}/remove', 'remove')
                ->name('instances.members.remove');
        });

        Route::controller(InstanceInvitationController::class)->group(function () {
            Route::post('/invitations', 'store')
                ->middleware('throttle:20,60,instance-invitations')
                ->name('instances.invitations.store');

            Route::post('/invitations/{invitation}/revoke', 'revoke')
                ->name('instances.invitations.revoke');
        });

        Route::controller(InstanceRequestController::class)->group(function () {
            Route::post('/requests', 'store')
                ->middleware('throttle:5,60,instance-requests')
                ->name('instances.requests.store');

            Route::post('/requests/{joinRequest}/approve', 'approve')
                ->name('instances.requests.approve');

            Route::post('/requests/{joinRequest}/decline', 'decline')
                ->name('instances.requests.decline');
        });
    });

Route::controller(InstanceInvitationController::class)
    ->prefix('instance-invitation')
    ->middleware('web')
    ->group(function () {
        // Only previews: a mail scanner or a link preview opening it uses nothing up
        Route::get('/', 'show')
            ->middleware('throttle:30,1,instance-invitation')
            ->name('instances.invitation.show');

        Route::post('/', 'accept')
            ->middleware(['auth', 'throttle:10,1,instance-invitation-accept'])
            ->name('instances.invitation.accept');
    });
