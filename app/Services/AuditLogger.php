<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;

class AuditLogger
{
    public function record(Request $request, string $action, ?object $record = null, array $details = [], ?User $actor = null): void
    {
        AuditLog::create([
            'user_id' => $actor?->id ?? $request->user()?->id,
            'action' => $action,
            'record_type' => $record ? $record::class : null,
            'record_id' => $record?->getKey(),
            'details' => $details ?: null,
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 500) ?: null,
        ]);
    }
}
