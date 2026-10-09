<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Member extends Model
{
    use HasFactory;

    protected $fillable = [
        'member_number', 'full_name', 'national_id', 'phone', 'email',
        'date_of_birth', 'gender', 'residence', 'joined_at', 'status',
    ];

    protected function casts(): array
    {
        return ['date_of_birth' => 'date', 'joined_at' => 'date'];
    }

    public function registrar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function qrCode(): HasOne
    {
        return $this->hasOne(QrCode::class)->latestOfMany();
    }

    public function qrCodes(): HasMany
    {
        return $this->hasMany(QrCode::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    public function duplicateFlags(): HasMany
    {
        return $this->hasMany(DuplicateFlag::class, 'member_one_id');
    }

    public function duplicateFlagsAsSecondMember(): HasMany
    {
        return $this->hasMany(DuplicateFlag::class, 'member_two_id');
    }

    public function importBatch(): BelongsTo
    {
        return $this->belongsTo(ImportBatch::class);
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'record_id')->where('record_type', self::class);
    }
}
