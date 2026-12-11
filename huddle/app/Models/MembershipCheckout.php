<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MembershipCheckout extends Model
{
    public const PENDING = 'pending';

    public const PAID = 'paid';

    public const FAILED = 'failed';

    public const EXPIRED = 'expired';

    public const CANCELLED = 'cancelled';

    public const NEEDS_REVIEW = 'needs_review';

    protected $fillable = [
        'member_id',
        'member_renewal_id',
        'checkout_reference',
        'provider_checkout_id',
        'amount_minor',
        'currency',
        'status',
        'hosted_url',
        'provider_transaction_id',
        'provider_status',
        'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'amount_minor' => 'integer',
            'paid_at' => 'datetime',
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

    public function payments(): HasMany
    {
        return $this->hasMany(MembershipPayment::class);
    }
}
