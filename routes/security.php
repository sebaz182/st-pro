<?php

use App\Http\Controllers\Security\ActivityController;
use App\Http\Controllers\Security\RoleController;
use App\Http\Controllers\Security\UserController;
use App\Http\Controllers\Security\UserInvitationController;
use App\Http\Controllers\Security\UserPasswordResetController;
use App\Http\Controllers\Security\UserStatusController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Security module: users, roles and activity log
|--------------------------------------------------------------------------
|
| Authorization is done by Policies (in controllers and Form Requests).
| EnsureUserIsActive runs in the whole "web" group.
|
*/

Route::middleware('auth')->group(function () {
    Route::resource('users', UserController::class)->except('show');

    Route::post('users/{user}/deactivate', [UserStatusController::class, 'deactivate'])
        ->name('users.deactivate');
    Route::post('users/{user}/activate', [UserStatusController::class, 'activate'])
        ->name('users.activate');

    Route::post('users/{user}/invitation', [UserInvitationController::class, 'resend'])
        ->middleware('throttle:user-invitation')
        ->name('users.invitation.resend');

    Route::post('users/{user}/password-reset', [UserPasswordResetController::class, 'send'])
        ->middleware('throttle:user-password-reset')
        ->name('users.password-reset.send');

    Route::resource('roles', RoleController::class)->except('show');

    Route::get('activity', [ActivityController::class, 'index'])->name('activity.index');
});
