<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MembershipPayment extends Model
{
    public const FEE = 'fee';

    public const DONATION = 'donation';

    public const PENDING = 'pending';

    public const PAID = 'paid';

    public const FAILED = 'failed';

    public const EXPIRED = 'expired';

    public const CANCELLED = 'cancelled';

    public const REFUNDED = 'refunded';

    public const NEEDS_REVIEW = 'needs_review';

    protected $fillable = [
        'member_id',
        'member_renewal_id',
        'membership_checkout_id',
        'kind',
        'method',
        'amount_minor',
        'currency',
        'status',
        'reference',
        'reason',
        'paid_at',
        'recorded_by',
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

    public function checkout(): BelongsTo
    {
        return $this->belongsTo(MembershipCheckout::class, 'membership_checkout_id');
    }

    public function adjustments(): HasMany
    {
        return $this->hasMany(MembershipPaymentAdjustment::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
