<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DuplicateFlag extends Model
{
    protected $fillable = [
        'member_one_id', 'member_two_id', 'match_type', 'similarity_score',
        'status', 'resolution_note', 'resolved_by', 'resolved_at',
    ];

    protected function casts(): array
    {
        return ['similarity_score' => 'decimal:2', 'resolved_at' => 'datetime'];
    }

    public function memberOne(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'member_one_id');
    }

    public function memberTwo(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'member_two_id');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }
}
