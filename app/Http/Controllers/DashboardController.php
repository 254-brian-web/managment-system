<?php

namespace App\Http\Controllers;

use Illuminate\View\View;
use Illuminate\Http\RedirectResponse;

class DashboardController extends Controller
{
    public function __invoke(): View|RedirectResponse
    {
        $user = request()->user();

        if (! $user->isApproved()) {
            return view('dashboard.pending');
        }

        return redirect()->route($user->isAdministrator() ? 'admin.dashboard' : 'staff.dashboard');
    }
}
