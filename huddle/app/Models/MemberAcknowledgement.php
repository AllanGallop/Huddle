<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MemberAcknowledgement extends Model
{
    protected $fillable = [
        'member_id',
        'member_renewal_id',
        'membership_document_id',
        'document_key',
        'document_version',
        'acknowledged_at',
        'actor_user_id',
        'method',
        'confirmation_note',
    ];

    protected function casts(): array
    {
        return [
            'acknowledged_at' => 'datetime',
        ];
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function renewal(): BelongsTo
    {
        return $this->belongsTo(MemberRenewal::class, 'member_renewal_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
