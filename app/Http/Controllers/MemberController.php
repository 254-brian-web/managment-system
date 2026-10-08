<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreMemberRequest;
use App\Http\Requests\UpdateMemberRequest;
use App\Models\Member;
use App\Services\AuditLogger;
use App\Services\QrCodeService;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class MemberController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Member::class);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
            'sort' => ['nullable', Rule::in(['member_number', 'full_name', 'joined_at', 'created_at'])],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
        ]);

        $query = Member::query();
        $search = trim((string) ($filters['search'] ?? ''));

        if ($search !== '') {
            $query->where(function ($query) use ($search): void {
                $query->where('member_number', 'like', "%{$search}%")
                    ->orWhere('full_name', 'like', "%{$search}%")
                    ->orWhere('national_id', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        $members = $query
            ->orderBy($filters['sort'] ?? 'created_at', $filters['direction'] ?? 'desc')
            ->paginate(15)
            ->withQueryString();

        return view('members.index', compact('members', 'filters'));
    }

    public function create(): View
    {
        Gate::authorize('create', Member::class);

        return view('members.create');
    }

    public function store(StoreMemberRequest $request, AuditLogger $auditLogger, QrCodeService $qrCodes): RedirectResponse
    {
        $member = DB::transaction(function () use ($request, $auditLogger, $qrCodes): Member {
            $member = $request->user()->registeredMembers()->create($request->validated());
            $qrCodes->ensureFor($member, $request->user());
            $auditLogger->record($request, 'member.created', $member, ['fields' => array_keys($request->validated())]);

            return $member;
        });

        return redirect()->route('members.show', $member)->with('status', 'Member registered successfully.');
    }

    public function show(Member $member): View
    {
        Gate::authorize('view', $member);

        $member->load(['registrar', 'qrCode', 'documents.uploader']);
        $auditHistory = $member->auditLogs()->with('user')->latest('created_at')->limit(20)->get();

        return view('members.show', compact('member', 'auditHistory'));
    }

    public function edit(Member $member): View
    {
        Gate::authorize('update', $member);

        return view('members.edit', compact('member'));
    }

    public function update(UpdateMemberRequest $request, Member $member, AuditLogger $auditLogger): RedirectResponse
    {
        $member->fill($request->validated());
        $changedFields = array_keys($member->getDirty());

        if ($changedFields !== []) {
            $member->save();
            $auditLogger->record($request, 'member.updated', $member, ['fields' => $changedFields]);
        }

        return redirect()->route('members.show', $member)->with('status', $changedFields === []
            ? 'No member details were changed.'
            : 'Member details updated successfully.');
    }

    public function updateStatus(Request $request, Member $member, AuditLogger $auditLogger): RedirectResponse
    {
        Gate::authorize('changeStatus', $member);

        $data = $request->validate([
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ]);

        $previousStatus = $member->status;

        if ($previousStatus !== $data['status']) {
            $member->status = $data['status'];
            $member->save();
            $auditLogger->record($request, 'member.status_changed', $member, [
                'from' => $previousStatus,
                'to' => $data['status'],
            ]);
        }

        return redirect()->route('members.show', $member)->with('status', $previousStatus === $data['status']
            ? 'Member status was already '.$data['status'].'.'
            : 'Member status updated successfully.');
    }
}
