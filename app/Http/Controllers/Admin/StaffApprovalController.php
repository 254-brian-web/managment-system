<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class StaffApprovalController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorizeAdministrator($request);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in(['pending', 'active', 'inactive', 'suspended'])],
        ]);

        $staff = User::query()
            ->select(['id', 'name', 'email', 'phone', 'role', 'status', 'created_at', 'approved_by', 'approved_at'])
            ->with('approver:id,name')
            ->whereIn('role', ['staff', 'admin'])
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->when($filters['search'] ?? null, function (Builder $query, string $search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('name', 'like', '%'.$search.'%')
                        ->orWhere('email', 'like', '%'.$search.'%');
                });
            })
            ->orderByDesc('created_at')
            ->paginate(15)
            ->withQueryString();

        return view('admin.staff.index', compact('staff', 'filters'));
    }

    public function show(Request $request, int $userId): View
    {
        $this->authorizeAdministrator($request);
        $user = User::query()
            ->select(['id', 'name', 'email', 'phone', 'role', 'status', 'created_at', 'approved_by', 'approved_at'])
            ->with('approver:id,name')
            ->findOrFail($userId);
        abort_unless(in_array($user->role, ['staff', 'admin'], true), 404);

        $history = AuditLog::query()
            ->with('user:id,name')
            ->where('record_type', User::class)
            ->where('record_id', $user->id)
            ->whereIn('action', [
                'staff.registration_requested',
                'staff.account_approved',
                'staff.account_deactivated',
                'staff.account_reactivated',
                'staff.account_updated',
            ])
            ->latest('id')
            ->limit(30)
            ->get();

        return view('admin.staff.show', compact('user', 'history'));
    }

    public function edit(Request $request, int $userId): View
    {
        $this->authorizeAdministrator($request);
        $user = User::query()->where('role', 'staff')->findOrFail($userId);

        return view('admin.staff.edit', compact('user'));
    }

    public function update(Request $request, int $userId, AuditLogger $audit): RedirectResponse
    {
        $this->authorizeAdministrator($request);
        $target = User::query()->where('role', 'staff')->findOrFail($userId);

        if (is_string($request->input('email'))) {
            $request->merge(['email' => mb_strtolower(trim($request->input('email')))]);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'string', 'email:rfc', 'max:255', Rule::unique('users', 'email')->ignore($target->id)],
            'phone' => ['required', 'string', 'regex:/^(?:(?:\\+?254)|0)[17]\\d{8}$/', 'max:13'],
        ], [
            'phone.regex' => 'Enter a Kenyan mobile number, for example 0712345678, 0112345678, +254712345678, or 254112345678.',
        ]);

        $changedFields = [];
        foreach (['name', 'email', 'phone'] as $field) {
            if ($target->{$field} !== $validated[$field]) {
                $changedFields[] = $field;
                $target->{$field} = $validated[$field];
            }
        }

        if ($changedFields !== []) {
            DB::transaction(function () use ($target, $changedFields, $request, $audit): void {
                $target->save();
                $audit->record($request, 'staff.account_updated', $target, ['changed_fields' => $changedFields]);
            });
        }

        return redirect()->route('admin.staff.show', $target)->with('status', 'Staff account details updated.');
    }

    public function approve(Request $request, int $userId, AuditLogger $audit): RedirectResponse
    {
        $this->authorizeAdministrator($request);
        $user = User::query()->select(['id', 'role', 'status', 'approved_by', 'approved_at'])->findOrFail($userId);
        abort_unless($user->role === 'staff' && $user->status === 'pending', 404);

        $user->forceFill([
            'status' => 'active',
            'approved_by' => $request->user()->id,
            'approved_at' => now(),
        ])->save();

        $audit->record($request, 'staff.account_approved', $user);

        return redirect()->route('admin.staff.index')->with('status', 'Staff account approved. The user can now sign in.');
    }

    public function deactivate(Request $request, int $userId, AuditLogger $audit): RedirectResponse
    {
        $this->authorizeAdministrator($request);
        abort_if($userId === $request->user()->id, 403, 'You cannot deactivate your own account.');

        $result = DB::transaction(function () use ($request, $userId, $audit): string {
            // Lock administrators in a consistent order so concurrent requests
            // cannot deactivate the final active administrator.
            $activeAdmins = User::query()->where('role', 'admin')->where('status', 'active')
                ->orderBy('id')->lockForUpdate()->pluck('id');
            $target = User::query()->select(['id', 'role', 'status', 'remember_token'])
                ->lockForUpdate()->findOrFail($userId);

            abort_unless(in_array($target->role, ['staff', 'admin'], true), 404);

            if ($target->status === 'inactive') {
                return 'already_inactive';
            }

            abort_unless(in_array($target->status, ['active', 'pending'], true), 409, 'This account is blocked for another reason and cannot be deactivated here.');
            abort_if($target->role === 'admin' && $target->status === 'active' && $activeAdmins->count() <= 1, 409, 'The last active administrator cannot be deactivated.');

            $previousStatus = $target->status;
            $target->forceFill([
                'status' => 'inactive',
                'remember_token' => Str::random(60),
            ])->save();

            $this->deleteDatabaseSessions($target->id);
            $audit->record($request, 'staff.account_deactivated', $target, [
                'from' => $previousStatus,
                'to' => 'inactive',
            ]);

            return 'deactivated';
        });

        $message = $result === 'already_inactive'
            ? 'This account is already inactive.'
            : 'Account deactivated. Existing database sessions were terminated where supported.';

        return redirect()->route('admin.staff.show', $userId)->with('status', $message);
    }

    public function reactivate(Request $request, int $userId, AuditLogger $audit): RedirectResponse
    {
        $this->authorizeAdministrator($request);
        abort_if($userId === $request->user()->id, 403, 'You cannot reactivate your own account.');

        $result = DB::transaction(function () use ($request, $userId, $audit): string {
            $target = User::query()->select(['id', 'role', 'status', 'approved_at'])
                ->lockForUpdate()->findOrFail($userId);
            abort_unless(in_array($target->role, ['staff', 'admin'], true), 404);

            abort_unless($target->status === 'inactive', 409, 'Only inactive accounts can be reactivated.');

            $lastStatusAction = AuditLog::query()
                ->where('record_type', User::class)
                ->where('record_id', $target->id)
                ->whereIn('action', ['staff.account_deactivated', 'staff.account_reactivated'])
                ->latest('id')
                ->first();

            abort_unless($lastStatusAction?->action === 'staff.account_deactivated', 409, 'This account has no current Staff Management deactivation to reverse.');
            $previousStatus = $lastStatusAction->details['from'] ?? null;
            abort_unless(in_array($previousStatus, ['active', 'pending'], true), 409, 'The original account state cannot be safely restored.');
            $restoreStatus = $target->approved_at !== null && $previousStatus === 'active' ? 'active' : 'pending';
            if ($restoreStatus === 'active') {
                abort_if($target->approved_at === null, 409, 'This account still requires administrator approval.');
            }

            $target->forceFill(['status' => $restoreStatus])->save();
            $audit->record($request, 'staff.account_reactivated', $target, [
                'from' => 'inactive',
                'to' => $restoreStatus,
            ]);

            return $restoreStatus;
        });

        $message = match ($result) {
            'active' => 'Account reactivated. The approved user can sign in again.',
            'pending' => 'Account restored to pending approval. Approval is still required before sign-in.',
        };

        return redirect()->route('admin.staff.show', $userId)->with('status', $message);
    }

    private function authorizeAdministrator(Request $request): void
    {
        abort_unless($request->user()?->isAdministrator(), 403);
    }

    private function deleteDatabaseSessions(int $userId): void
    {
        if (config('session.driver') !== 'database') {
            return;
        }

        $connection = config('session.connection');
        $table = config('session.table', 'sessions');
        if (Schema::connection($connection)->hasTable($table)) {
            DB::connection($connection)->table($table)->where('user_id', $userId)->delete();
        }
    }
}
