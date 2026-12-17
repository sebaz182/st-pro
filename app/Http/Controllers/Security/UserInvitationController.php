<?php

namespace App\Http\Controllers\Security;

use App\Actions\Security\ResendUserInvitation;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class UserInvitationController extends Controller
{
    /**
     * Resend the invitation to a pending user: the previous token is replaced.
     */
    public function resend(Request $request, User $user, ResendUserInvitation $resendInvitation): RedirectResponse
    {
        $this->authorize('resendInvitation', $user);

        $resendInvitation->handle($request->user(), $user);

        return back()->with('success', __('users.flash.invitation_resent', ['email' => $user->email]));
    }
}
