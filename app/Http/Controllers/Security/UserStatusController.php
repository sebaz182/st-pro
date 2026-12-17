<?php

namespace App\Http\Controllers\Security;

use App\Actions\Security\ActivateUser;
use App\Actions\Security\DeactivateUser;
use App\Http\Controllers\Controller;
use App\Http\Requests\Security\DeactivateUserRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class UserStatusController extends Controller
{
    public function deactivate(DeactivateUserRequest $request, User $user, DeactivateUser $deactivateUser): RedirectResponse
    {
        $deactivateUser->handle($request->user(), $user);

        return back()->with('success', __('users.flash.deactivated'));
    }

    public function activate(Request $request, User $user, ActivateUser $activateUser): RedirectResponse
    {
        $this->authorize('activate', $user);

        $invitationSent = $activateUser->handle($request->user(), $user);

        $message = $invitationSent
            ? __('users.flash.activated_invitation_sent', ['email' => $user->email])
            : __('users.flash.activated');

        return back()->with('success', $message);
    }
}
