<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\RegisteredStaffController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\MemberController;
use App\Http\Controllers\MemberDocumentController;
use App\Http\Controllers\MemberImportController;
use App\Http\Controllers\MemberIntelligenceController;
use App\Http\Controllers\MemberQrCodeController;
use App\Http\Controllers\PublicMemberVerificationController;
use Illuminate\Support\Facades\Auth;

Route::redirect('/', '/login');

Route::get('/verify/{token}', [PublicMemberVerificationController::class, 'show'])
    ->where('token', '[a-f0-9]{64}')
    ->middleware('throttle:10,1')
    ->name('verification.show');
Route::post('/verify/{token}', [PublicMemberVerificationController::class, 'submit'])
    ->where('token', '[a-f0-9]{64}')
    ->middleware('throttle:5,1')
    ->name('verification.submit');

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
    Route::get('/members/import', [MemberImportController::class, 'index'])->name('members.import');
    Route::post('/members/import', [MemberImportController::class, 'store'])->name('members.import.store');
    Route::get('/members/import/{batch}', [MemberImportController::class, 'show'])->name('members.import.show');
    Route::post('/members/import/{batch}/confirm', [MemberImportController::class, 'confirm'])->name('members.import.confirm');
    Route::get('/members/intelligence', MemberIntelligenceController::class)->name('members.intelligence');
    Route::resource('members', MemberController::class)->only(['index', 'create', 'store', 'show', 'edit', 'update']);
    Route::post('/members/{member}/qr-code', [MemberQrCodeController::class, 'generate'])->name('members.qr.generate');
    Route::post('/members/{member}/qr-code/replace', [MemberQrCodeController::class, 'replace'])->name('members.qr.replace');
    Route::post('/members/{member}/qr-code/revoke', [MemberQrCodeController::class, 'revoke'])->name('members.qr.revoke');
    Route::get('/members/{member}/qr-code', [MemberQrCodeController::class, 'show'])->name('members.qr.show');
    Route::post('/members/{member}/documents', [MemberDocumentController::class, 'store'])->name('members.documents.store');
    Route::get('/members/{member}/documents/{document}', [MemberDocumentController::class, 'download'])->name('members.documents.download');
    Route::delete('/members/{member}/documents/{document}', [MemberDocumentController::class, 'destroy'])->name('members.documents.destroy');
    Route::patch('/members/{member}/status', [MemberController::class, 'updateStatus'])->name('members.status');
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
});
