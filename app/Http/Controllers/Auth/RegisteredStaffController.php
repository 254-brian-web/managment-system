<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Http\Requests\StaffRegistrationRequest;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class RegisteredStaffController extends Controller
{
    public function create(): View|RedirectResponse
    {
        return Auth::check() ? redirect()->route('dashboard') : view('auth.register');
    }

    public function store(StaffRegistrationRequest $request, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validated();

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'],
            'password' => $data['password'],
        ]);

        // Public input never controls privilege or approval fields.
        $user->forceFill(['role' => 'staff', 'status' => 'pending', 'approved_by' => null, 'approved_at' => null])->save();

        $audit->record($request, 'staff.registration_requested', $user);

        return redirect()->route('login')->with('status', 'Your request was submitted. An administrator must approve your account before you can access member records.');
    }
}
