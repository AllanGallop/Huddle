<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MembershipPaymentAdjustment extends Model
{
    protected $fillable = [
        'membership_payment_id',
        'amount_minor',
        'reason',
        'recorded_by',
    ];

    protected function casts(): array
    {
        return [
            'amount_minor' => 'integer',
        ];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(MembershipPayment::class, 'membership_payment_id');
    }
}
