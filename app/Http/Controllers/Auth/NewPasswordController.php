<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Security\ResetUserPassword;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ResetPasswordRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class NewPasswordController extends Controller
{
    /**
     * Show the password reset page.
     */
    public function create(Request $request): Response
    {
        return Inertia::render('auth/ResetPassword', [
            'email' => $request->email,
            'token' => $request->route('token'),
        ]);
    }

    /**
     * Handle an incoming new password request. Only active users can reset
     * their password; an unknown email gets the same error as an invalid token.
     *
     * @throws ValidationException
     */
    public function store(ResetPasswordRequest $request, ResetUserPassword $resetPassword): RedirectResponse
    {
        $status = $resetPassword->handle(
            $request->validated('email'),
            $request->validated('token'),
            $request->validated('password'),
        );

        if ($status === Password::PasswordReset) {
            return to_route('login')->with('status', __($status));
        }

        throw ValidationException::withMessages([
            'email' => [__($status)],
        ]);
    }
}
