<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Security\AcceptUserInvitation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\AcceptInvitationRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class AcceptInvitationController extends Controller
{
    /**
     * Show the "choose your password" page of an invitation link.
     */
    public function show(Request $request, string $token, AcceptUserInvitation $acceptInvitation): Response
    {
        $email = Str::lower(trim((string) $request->query('email', '')));

        return Inertia::render('auth/AcceptInvitation', [
            'token' => $token,
            'email' => $email,
            'valid' => $acceptInvitation->findInvitedUser($email, $token) !== null,
        ]);
    }

    /**
     * Accept the invitation. No automatic login: redirect to the login page.
     */
    public function store(AcceptInvitationRequest $request, AcceptUserInvitation $acceptInvitation): RedirectResponse
    {
        $acceptInvitation->handle(
            $request->validated('email'),
            $request->validated('token'),
            $request->validated('password'),
        );

        return to_route('login')->with('status', __('invitations.accepted'));
    }
}
