
<?php

use App\Http\Controllers\PublicMemberStatusScannerController;
use App\Http\Controllers\PublicMemberStatusFormController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\AccountSettingsController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisteredStaffController;
use App\Http\Controllers\Admin\StaffApprovalController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\MemberController;
use App\Http\Controllers\MemberCardController;
use App\Http\Controllers\MemberDocumentController;
use App\Http\Controllers\MemberImportController;
use App\Http\Controllers\MemberIntelligenceController;
use App\Http\Controllers\DuplicateReviewController;
use App\Http\Controllers\ReportsController;
use App\Http\Controllers\MemberQrCodeController;
use App\Http\Controllers\PublicMemberVerificationController;
use Illuminate\Support\Facades\Auth;

Route::redirect('/', '/login');

Route::get('/membership-status', PublicMemberStatusScannerController::class)
    ->name('membership.scanner');
Route::get('/membership-status/verify', [PublicMemberStatusFormController::class, 'show'])
    ->middleware('throttle:10,1')
    ->name('membership.status.form');
Route::post('/membership-status/verify', [PublicMemberStatusFormController::class, 'submit'])
    ->middleware('throttle:5,1')
    ->name('membership.status.submit');
Route::get('/membership-status/card/{member}', [MemberCardController::class, 'publicShow'])
    ->middleware(['signed', 'throttle:10,1'])
    ->whereNumber('member')
    ->name('public.membership.card.show');
Route::get('/membership-status/card/{member}/download', [MemberCardController::class, 'publicDownload'])
    ->middleware(['signed', 'throttle:10,1'])
    ->whereNumber('member')
    ->name('public.membership.card.download');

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
    Route::get('/forgot-password', [PasswordResetController::class, 'requestForm'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'sendResetLink'])->middleware('throttle:5,1')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'resetForm'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:10,1')->name('password.update');
    Route::get('/staff/register', [RegisteredStaffController::class, 'create'])->name('staff.register');
    Route::post('/staff/register', [RegisteredStaffController::class, 'store'])->name('staff.register.store');
});

Route::middleware(['session.timeout', 'auth'])->group(function (): void {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
    Route::post('/session/keep-alive', fn () => response()->json(['ok' => true]))->name('session.keep-alive');
});

Route::get('/session/status', fn () => response()->json(['authenticated' => Auth::check()]))
    ->middleware('session.timeout')
    ->name('session.status');

Route::middleware(['session.timeout', 'auth', 'role:admin'])->prefix('admin')->name('admin.')->group(function (): void {
    Route::get('/account/settings', [AccountSettingsController::class, 'show'])->name('account.settings');
    Route::put('/account/settings/email', [AccountSettingsController::class, 'updateEmail'])->name('account.settings.email');
    Route::put('/account/settings/password', [AccountSettingsController::class, 'updatePassword'])->name('account.settings.password');
    Route::get('/staff', [StaffApprovalController::class, 'index'])->name('staff.index');
    Route::post('/staff/{userId}/approve', [StaffApprovalController::class, 'approve'])->name('staff.approve');
    Route::get('/staff/{userId}/edit', [StaffApprovalController::class, 'edit'])->whereNumber('userId')->name('staff.edit');
    Route::put('/staff/{userId}', [StaffApprovalController::class, 'update'])->whereNumber('userId')->name('staff.update');
    Route::get('/staff/{userId}', [StaffApprovalController::class, 'show'])->name('staff.show');
    Route::patch('/staff/{userId}/deactivate', [StaffApprovalController::class, 'deactivate'])->name('staff.deactivate');
    Route::patch('/staff/{userId}/reactivate', [StaffApprovalController::class, 'reactivate'])->name('staff.reactivate');
});

Route::middleware(['session.timeout', 'auth', 'role:admin,staff'])->group(function (): void {
    Route::get('/reports', [ReportsController::class, 'index'])->name('reports.index');
    Route::get('/reports/export', [ReportsController::class, 'export'])->name('reports.export');
    Route::get('/audit-logs', AuditLogController::class)->name('audit-logs.index');
    Route::get('/admin/dashboard', [DashboardController::class, 'admin'])->middleware('role:admin')->name('admin.dashboard');
    Route::get('/staff/dashboard', [DashboardController::class, 'staff'])->middleware('role:staff')->name('staff.dashboard');
    Route::get('/members/import', [MemberImportController::class, 'index'])->name('members.import');
    Route::post('/members/import', [MemberImportController::class, 'store'])->name('members.import.store');
    Route::get('/members/import/{batch}', [MemberImportController::class, 'show'])->name('members.import.show');
    Route::post('/members/import/{batch}/confirm', [MemberImportController::class, 'confirm'])->name('members.import.confirm');
    Route::get('/members/duplicate-review', [DuplicateReviewController::class, 'index'])->name('members.duplicate-review.index');
    Route::post('/members/duplicate-review/{memberOne}/{memberTwo}/{matchType}/review', [DuplicateReviewController::class, 'markReviewed'])
        ->whereNumber('memberOne')->whereNumber('memberTwo')
        ->where('matchType', 'member_number|national_id|email|phone|full_name')
        ->name('members.duplicate-review.mark-reviewed');
    Route::get('/members/intelligence', MemberIntelligenceController::class)->name('members.intelligence');
    Route::get('/members/intelligence/export', [MemberIntelligenceController::class, 'export'])->name('members.intelligence.export');
    Route::get('/members/export', [MemberController::class, 'export'])->name('members.export');
    Route::resource('members', MemberController::class)->only(['index', 'create', 'store', 'show', 'edit', 'update']);
    Route::post('/members/{member}/qr-code', [MemberQrCodeController::class, 'generate'])->name('members.qr.generate');
    Route::post('/members/{member}/qr-code/replace', [MemberQrCodeController::class, 'replace'])->name('members.qr.replace');
    Route::post('/members/{member}/qr-code/revoke', [MemberQrCodeController::class, 'revoke'])->name('members.qr.revoke');
    Route::get('/members/{member}/qr-code', [MemberQrCodeController::class, 'show'])->name('members.qr.show');
    Route::get('/members/{member}/membership-card', [MemberCardController::class, 'show'])->name('members.card.show');
    Route::get('/members/{member}/membership-card/download', [MemberCardController::class, 'download'])->name('members.card.download');
    Route::post('/members/{member}/documents', [MemberDocumentController::class, 'store'])->name('members.documents.store');
    Route::get('/members/{member}/documents/{document}', [MemberDocumentController::class, 'download'])->name('members.documents.download');
    Route::get('/members/{member}/documents/{document}/preview', [MemberDocumentController::class, 'preview'])->name('members.documents.preview');
    Route::delete('/members/{member}/documents/{document}', [MemberDocumentController::class, 'destroy'])->name('members.documents.destroy');
    Route::patch('/members/{member}/status', [MemberController::class, 'updateStatus'])->name('members.status');
});
