<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class MembershipRenewal extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'name',
        'start_date',
        'end_date',
        'opens_on',
        'closes_on',
        'fee_minor',
        'currency',
        'payment_required',
        'self_service_enabled',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'opens_on' => 'date',
            'closes_on' => 'date',
            'fee_minor' => 'integer',
            'payment_required' => 'boolean',
            'self_service_enabled' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (MembershipRenewal $period): void {
            if (! filled($period->currency)) {
                $period->currency = (string) config('membership.default_currency', 'GBP');
            }
        });
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(MembershipRenewalAssignment::class);
    }

    public function renewals(): HasMany
    {
        return $this->hasMany(MemberRenewal::class);
    }

    public function covers(?Carbon $on = null): bool
    {
        $day = ($on ?? now())->copy()->startOfDay();

        return $this->start_date !== null
            && $this->end_date !== null
            && $this->start_date->lte($day)
            && $this->end_date->gte($day);
    }

    public function isCurrent(): bool
    {
        return $this->covers();
    }

    /**
     * @return 'current'|'upcoming'|'past'
     */
    public function periodStatus(?Carbon $on = null): string
    {
        $day = ($on ?? now())->copy()->startOfDay();

        if ($this->start_date !== null && $this->start_date->gt($day)) {
            return 'upcoming';
        }

        if ($this->covers($on)) {
            return 'current';
        }

        return 'past';
    }

    public function isOpenForRenewal(?Carbon $on = null): bool
    {
        if (! $this->self_service_enabled || $this->opens_on === null || $this->closes_on === null) {
            return false;
        }

        $day = ($on ?? now())->copy()->startOfDay();

        return $this->opens_on->lte($day) && $this->closes_on->gte($day);
    }
}
