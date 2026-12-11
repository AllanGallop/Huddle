<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MemberRenewal extends Model
{
    public const DRAFT = 'draft';

    public const DETAILS_CONFIRMED = 'details_confirmed';

    public const DECLARATIONS_CONFIRMED = 'declarations_confirmed';

    public const AWAITING_PAYMENT = 'awaiting_payment';

    public const NEEDS_REVIEW = 'needs_review';

    public const COMPLETED = 'completed';

    public const CANCELLED = 'cancelled';

    protected $fillable = [
        'member_id',
        'membership_renewal_id',
        'state',
        'details_confirmed_at',
        'completed_at',
        'method',
        'administered_by',
        'confirmation_note',
        'donation_minor',
    ];

    protected function casts(): array
    {
        return [
            'details_confirmed_at' => 'datetime',
            'completed_at' => 'datetime',
            'donation_minor' => 'integer',
        ];
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(MembershipRenewal::class, 'membership_renewal_id');
    }

    public function acknowledgements(): HasMany
    {
        return $this->hasMany(MemberAcknowledgement::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(MembershipPayment::class);
    }

    public function checkouts(): HasMany
    {
        return $this->hasMany(MembershipCheckout::class);
    }

    public function administrator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'administered_by');
    }
}
