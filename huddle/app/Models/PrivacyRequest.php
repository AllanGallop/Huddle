<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PrivacyRequest extends Model
{
    public const TYPES = ['access', 'rectification', 'erasure', 'restriction', 'objection', 'other'];

    public const OPEN = 'open';

    public const IN_PROGRESS = 'in_progress';

    public const COMPLETED = 'completed';

    public const REJECTED = 'rejected';

    protected $fillable = [
        'type',
        'member_id',
        'user_id',
        'received_on',
        'verification_status',
        'owner_user_id',
        'due_on',
        'due_adjustment_reason',
        'status',
        'completed_on',
    ];

    protected function casts(): array
    {
        return [
            'received_on' => 'date',
            'due_on' => 'date',
            'completed_on' => 'date',
        ];
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function subjectUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(PrivacyRequestEvent::class);
    }

    public function exports(): HasMany
    {
        return $this->hasMany(PrivacyExport::class);
    }
}
