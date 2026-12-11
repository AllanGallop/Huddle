<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PrivacyExport extends Model
{
    protected $fillable = [
        'privacy_request_id',
        'member_id',
        'user_id',
        'stored_path',
        'manifest',
        'redactions',
        'reviewed_by',
        'reviewed_at',
        'disclosed_at',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'manifest' => 'array',
            'redactions' => 'array',
            'reviewed_at' => 'datetime',
            'disclosed_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(PrivacyRequest::class, 'privacy_request_id');
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
