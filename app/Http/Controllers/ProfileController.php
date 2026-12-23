<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        return view('profile.edit', ['user' => $request->user()]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        $this->refuseSharedAccounts($request);

        $validated = $request->validate([
            'name'  => 'required|string|max:150',
            'email' => 'required|email|max:200|unique:users,email,' . $user->id,
            'phone' => 'nullable|string|max:20',
        ]);

        // A new email is a new way to reset the password, so it needs the current password
        // and has to be confirmed again.
        if (strcasecmp($validated['email'], $user->email) !== 0) {
            $request->validate(['current_password' => 'required|current_password']);
            $validated['email_verified_at'] = null;
        }

        $user->update($validated);

        return back()->with('success', 'Profile updated successfully.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $this->refuseSharedAccounts($request);

        $request->validate([
            'current_password' => 'required|current_password',
            'password'         => ['required', 'confirmed', Password::min(8)->mixedCase()->numbers()],
        ]);

        $request->user()->update([
            'password' => Hash::make($request->password),
        ]);

        // Other browsers, "remember me" cookies and API tokens lose access; this session stays.
        \App\Support\SessionRevoker::afterPasswordChange($request->user(), $request->session()->getId());

        return back()->with('success', 'Password changed successfully.');
    }

    /** The shared client proxy, and anyone acting inside a client or impersonating, must not change the account's login details. */
    private function refuseSharedAccounts(Request $request): void
    {
        abort_if(
            $request->user()->is_partner_proxy || session()->has('partner_origin_user_id') || session()->has('superadmin_id'),
            403,
            'This account is managed by its owner and cannot be changed from here.'
        );
    }
}
