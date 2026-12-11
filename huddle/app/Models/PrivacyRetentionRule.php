<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PrivacyRetentionRule extends Model
{
    protected $fillable = [
        'category',
        'clock_event',
        'days',
        'enabled',
        'approved_by',
        'approved_at',
    ];

    protected function casts(): array
    {
        return [
            'days' => 'integer',
            'enabled' => 'boolean',
            'approved_at' => 'datetime',
        ];
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function isApproved(): bool
    {
        return $this->enabled && $this->approved_at !== null;
    }
}
