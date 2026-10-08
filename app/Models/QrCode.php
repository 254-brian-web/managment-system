<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QrCode extends Model
{
    protected $fillable = ['member_id', 'token_hash', 'generated_at', 'revoked_at', 'generated_by'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['generated_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function generator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'generated_by');
    }
}
