<?php

namespace App\Models;

use Database\Factories\MemberFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class Member extends Model
{
    /** @use HasFactory<MemberFactory> */
    use HasFactory;

    public const LIFECYCLE_CURRENT = 'current';

    public const LIFECYCLE_FORMER = 'former';

    public const LIFECYCLE_SUSPENDED = 'suspended';

    public const LIFECYCLE_TERMINATED = 'terminated';

    public const LIFECYCLE_DECEASED = 'deceased';

    public const LIFECYCLES = [
        self::LIFECYCLE_CURRENT,
        self::LIFECYCLE_FORMER,
        self::LIFECYCLE_SUSPENDED,
        self::LIFECYCLE_TERMINATED,
        self::LIFECYCLE_DECEASED,
    ];

    public const ELIGIBLE = 'eligible';

    public const RESTRICTED = 'restricted';

    public const CONTACT_FIELDS = [
        'name',
        'date_of_birth',
        'email',
        'telephone',
        'address_line_1',
        'address_line_2',
        'locality',
        'region',
        'postal_code',
        'country',
        'emergency_contact_name',
        'emergency_contact_relationship',
        'emergency_contact_telephone',
        'joined_on',
    ];

    protected $fillable = self::CONTACT_FIELDS;

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'joined_on' => 'date',
            'details_confirmed_at' => 'datetime',
            'imported_at' => 'datetime',
            'erased_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(MembershipRenewalAssignment::class);
    }

    public function renewals(): HasMany
    {
        return $this->hasMany(MemberRenewal::class);
    }

    public function acknowledgements(): HasMany
    {
        return $this->hasMany(MemberAcknowledgement::class);
    }

    public function communicationPreferences(): HasMany
    {
        return $this->hasMany(MemberCommunicationPreference::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(MembershipPayment::class);
    }

    public function claimTokens(): HasMany
    {
        return $this->hasMany(MemberClaimToken::class);
    }

    public function blocksRenewal(): bool
    {
        return in_array($this->lifecycle, [
            self::LIFECYCLE_SUSPENDED,
            self::LIFECYCLE_TERMINATED,
            self::LIFECYCLE_DECEASED,
            self::LIFECYCLE_FORMER,
        ], true) || $this->renewal_eligibility === self::RESTRICTED;
    }

    public function canRenew(): bool
    {
        return $this->lifecycle === self::LIFECYCLE_CURRENT
            && $this->renewal_eligibility === self::ELIGIBLE
            && $this->erased_at === null;
    }

    /**
     * @return 'active'|'expired'|'restricted'|'none'
     */
    public function coverageLabel(?Carbon $on = null): string
    {
        $assignments = $this->relationLoaded('assignments')
            ? $this->assignments
            : $this->assignments()->with('membershipRenewal')->get();

        if ($assignments->isEmpty()) {
            return 'none';
        }

        if (in_array($this->lifecycle, [
            self::LIFECYCLE_SUSPENDED,
            self::LIFECYCLE_TERMINATED,
            self::LIFECYCLE_DECEASED,
        ], true)) {
            return 'restricted';
        }

        $covers = $assignments->contains(
            fn (MembershipRenewalAssignment $assignment): bool => (bool) $assignment->membershipRenewal?->covers($on),
        );

        if ($this->lifecycle === self::LIFECYCLE_CURRENT && $covers) {
            return 'active';
        }

        return 'expired';
    }

    public function hasSharedEmail(): bool
    {
        if (! filled($this->email)) {
            return false;
        }

        return static::query()
            ->where('id', '!=', $this->id)
            ->whereRaw('LOWER(email) = ?', [mb_strtolower((string) $this->email)])
            ->exists();
    }
}
