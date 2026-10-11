<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\ImportBatch;
use App\Models\Member;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AuditLogController extends Controller
{
    private const ENTITIES = [
        'member' => Member::class,
        'user' => User::class,
        'import_batch' => ImportBatch::class,
    ];

    public function __invoke(Request $request): View
    {
        Gate::authorize('viewAny', AuditLog::class);

        $filters = $request->validate([
            'actor' => ['nullable', 'string', 'max:100'],
            'action' => ['nullable', 'string', 'max:80'],
            'entity' => ['nullable', Rule::in(['member', 'user', 'import_batch', 'none'])],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', Rule::when($request->filled('date_from'), ['after_or_equal:date_from'])],
        ]);

        $logs = AuditLog::query()
            ->with('user:id,name')
            ->when($filters['actor'] ?? null, fn ($query, string $actor) => $query->whereHas(
                'user', fn ($users) => $users->where('name', 'like', '%'.$actor.'%')
            ))
            ->when($filters['action'] ?? null, fn ($query, string $action) => $query->where('action', 'like', '%'.$action.'%'))
            ->when($filters['entity'] ?? null, function ($query, string $entity): void {
                if ($entity === 'none') {
                    $query->whereNull('record_type');
                } else {
                    $query->where('record_type', self::ENTITIES[$entity]);
                }
            })
            ->when($filters['date_from'] ?? null, fn ($query, string $date) => $query->whereDate('created_at', '>=', $date))
            ->when($filters['date_to'] ?? null, fn ($query, string $date) => $query->whereDate('created_at', '<=', $date))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        $entries = $logs->through(fn (AuditLog $log): array => [
            'created_at' => $log->created_at,
            'actor' => $log->user?->name ?? 'System or unavailable account',
            'action' => $log->action,
            'entity' => $this->entityLabel($log),
            'details' => $this->safeDetails($log->details ?? []),
        ]);

        return view('audit-logs.index', compact('entries', 'filters'));
    }

    private function entityLabel(AuditLog $log): string
    {
        $labels = [
            Member::class => 'Member',
            User::class => 'User',
            ImportBatch::class => 'Import batch',
        ];

        if ($log->record_type === null) {
            return '—';
        }

        $label = $labels[$log->record_type] ?? 'Other record';

        return $log->record_id === null ? $label : $label.' #'.$log->record_id;
    }

    private function safeDetails(array $details): string
    {
        $parts = [];
        $safeFields = ['member_number', 'full_name', 'national_id', 'phone', 'email', 'date_of_birth', 'gender', 'residence', 'joined_at', 'status'];
        $fields = is_array($details['fields'] ?? null) ? array_filter($details['fields'], 'is_string') : [];
        $changedFields = array_values(array_intersect($safeFields, $fields));
        if ($changedFields !== []) {
            $parts[] = 'Fields: '.implode(', ', $changedFields);
        }

        $statuses = ['active', 'inactive', 'pending', 'suspended'];
        foreach (['from' => 'From', 'to' => 'To'] as $key => $label) {
            if (in_array($details[$key] ?? null, $statuses, true)) {
                $parts[] = $label.': '.$details[$key];
            }
        }

        if (($details['source'] ?? null) === 'csv_import') {
            $parts[] = 'Source: CSV import';
        }
        if (($details['reason'] ?? null) === 'approval_pending') {
            $parts[] = 'Reason: approval pending';
        } elseif (($details['reason'] ?? null) === 'account_unavailable') {
            $parts[] = 'Reason: account unavailable';
        }

        foreach (['total_rows' => 'Rows', 'imported_rows' => 'Imported', 'duplicate_rows' => 'Duplicates', 'invalid_rows' => 'Invalid', 'valid_rows' => 'Valid', 'lock_minutes' => 'Lock minutes'] as $key => $label) {
            if (isset($details[$key]) && is_int($details[$key]) && $details[$key] >= 0) {
                $parts[] = $label.': '.$details[$key];
            }
        }

        return $parts === [] ? '—' : implode(' · ', $parts);
    }
}
