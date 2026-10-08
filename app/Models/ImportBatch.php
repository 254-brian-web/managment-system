<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ImportBatch extends Model
{
    protected $fillable = [
        'uploaded_by', 'original_filename', 'total_rows', 'valid_rows', 'duplicate_rows',
        'invalid_rows', 'imported_rows', 'status', 'summary', 'completed_at',
    ];

    protected function casts(): array
    {
        return ['summary' => 'array', 'completed_at' => 'datetime'];
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function members(): HasMany
    {
        return $this->hasMany(Member::class);
    }
}
