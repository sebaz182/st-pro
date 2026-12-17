<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Security\UpdateOwnPassword;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\PasswordUpdateRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PasswordController extends Controller
{
    /**
     * Show the user's password settings page.
     */
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/Password', [
            'status' => $request->session()->get('status'),
        ]);
    }

    /**
     * Update the user's password and close their other sessions.
     */
    public function update(PasswordUpdateRequest $request, UpdateOwnPassword $updateOwnPassword): RedirectResponse
    {
        $updateOwnPassword->handle($request->user(), $request->validated('password'), $request->session());

        return back();
    }
}
