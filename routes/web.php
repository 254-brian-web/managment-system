<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\RegisteredStaffController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\MemberController;
use Illuminate\Support\Facades\Auth;

Route::redirect('/', '/login');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->name('login.store');
    Route::get('/staff/register', [RegisteredStaffController::class, 'create'])->name('staff.register');
    Route::post('/staff/register', [RegisteredStaffController::class, 'store'])->name('staff.register.store');
});

Route::middleware('auth')->group(function (): void {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::view('/admin/dashboard', 'dashboard.index', ['isAdmin' => true])->middleware('role:admin')->name('admin.dashboard');
    Route::view('/staff/dashboard', 'dashboard.index', ['isAdmin' => false])->middleware('role:staff')->name('staff.dashboard');
    Route::resource('members', MemberController::class)->only(['index', 'create', 'store', 'show', 'edit', 'update']);
    Route::patch('/members/{member}/status', [MemberController::class, 'updateStatus'])->name('members.status');
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
});
