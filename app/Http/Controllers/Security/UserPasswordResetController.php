<?php

namespace App\Http\Controllers\Security;

use App\Actions\Security\SendUserPasswordReset;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class UserPasswordResetController extends Controller
{
    /**
     * Send a password reset link to an active user (rule 12).
     */
    public function send(Request $request, User $user, SendUserPasswordReset $sendPasswordReset): RedirectResponse
    {
        $this->authorize('sendPasswordReset', $user);

        if (! $sendPasswordReset->handle($request->user(), $user)) {
            return back()->with('error', __('users.flash.password_reset_throttled'));
        }

        return back()->with('success', __('users.flash.password_reset_sent', ['email' => $user->email]));
    }
}
