<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AccountSettingsController extends Controller
{
    public function show(Request $request): View
    {
        return view('admin.account-settings', ['user' => $request->user()]);
    }

    public function updateEmail(Request $request): RedirectResponse
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => mb_strtolower(trim($request->input('email')))]);
        }

        $user = $request->user();
        $data = $request->validate([
            'email' => ['required', 'string', 'email:rfc', 'max:255', Rule::unique('users', 'email')->ignore($user->getKey())],
        ]);

        if (strcasecmp($user->email, $data['email']) !== 0) {
            $user->email_verified_at = null;
        }

        $user->email = $data['email'];
        $user->save();

        return redirect()->route('admin.account.settings')->with('status', 'Email address updated.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', 'min:10', 'max:200', 'confirmed'],
        ]);

        $request->user()->forceFill(['password' => $data['password']])->save();

        return redirect()->route('admin.account.settings')->with('status', 'Password updated.');
    }
}
