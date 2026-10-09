<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Http\Requests\LoginRequest;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    public function create(): View|RedirectResponse
    {
        return Auth::check() ? redirect()->route('dashboard') : view('auth.login');
    }

    public function store(LoginRequest $request, AuditLogger $audit): RedirectResponse
    {
        $credentials = $request->validated();

        $identity = mb_strtolower(trim($credentials['login']));
        $key = 'login:'.hash('sha256', $identity.'|'.$request->ip());
        $user = User::whereRaw('LOWER(email) = ?', [$identity])
            ->orWhereRaw('LOWER(username) = ?', [$identity])
            ->first();

        if (RateLimiter::tooManyAttempts($key, 5) || ($user?->locked_until && $user->locked_until->isFuture())) {
            throw ValidationException::withMessages(['login' => 'Sign-in is temporarily locked. Please try again in 15 minutes.']);
        }

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            RateLimiter::hit($key, 900);

            if ($user) {
                $attempts = $user->failed_login_attempts + 1;
                $accountLocked = $attempts >= 5;
                $user->forceFill([
                    'failed_login_attempts' => $accountLocked ? 0 : $attempts,
                    'locked_until' => $accountLocked ? now()->addMinutes(15) : null,
                ])->save();
            } else {
                $accountLocked = false;
            }

            $audit->record($request, 'login.failed', $user, ['identifier_hash' => hash('sha256', $identity)], $user);
            if ($accountLocked) {
                $audit->record($request, 'login.account_locked', $user, ['lock_minutes' => 15], $user);
            }
            throw ValidationException::withMessages(['login' => 'These sign-in details could not be verified.']);
        }

        if ($user->status === 'pending') {
            $audit->record($request, 'login.blocked', $user, ['reason' => 'approval_pending'], $user);
            throw ValidationException::withMessages(['login' => 'Your account is awaiting administrator approval. You can sign in after it is approved.']);
        }

        if ($user->status !== 'active' || ($user->locked_until && $user->locked_until->isFuture())) {
            $audit->record($request, 'login.blocked', $user, ['reason' => 'account_unavailable'], $user);
            throw ValidationException::withMessages(['login' => 'This account cannot sign in. Contact an administrator.']);
        }

        $user->forceFill(['failed_login_attempts' => 0, 'locked_until' => null])->save();
        RateLimiter::clear($key);
        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();
        $audit->record($request, 'login.succeeded', $user);

        return redirect()->intended(route('dashboard'));
    }

    public function destroy(Request $request, AuditLogger $audit): RedirectResponse
    {
        $audit->record($request, 'logout');
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', 'You have signed out.');
    }
}
