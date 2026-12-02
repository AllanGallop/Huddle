<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrganizationSetting extends Model
{
    protected $fillable = [
        'account_name',
        'bank_name',
        'sort_code',
        'account_number',
        'iban',
        'payment_instructions',
        'contact_email',
        'contact_phone',
        'organisation_name',
        'address',
        'finance_email',
        'logo_path',
        'favicon_path',
        'banner_light_path',
        'banner_dark_path',
    ];

    public static function instance(): self
    {
        return static::query()->firstOrCreate([]);
    }

    public function hasBankDetails(): bool
    {
        return $this->account_name
            || $this->bank_name
            || $this->sort_code
            || $this->account_number
            || $this->iban;
    }

    public function hasContactDetails(): bool
    {
        return $this->organisation_name
            || $this->address
            || $this->contact_email
            || $this->contact_phone
            || $this->finance_email;
    }

    public function invoiceEmail(): ?string
    {
        return $this->finance_email ?: $this->contact_email;
    }

    public function hasCustomBranding(): bool
    {
        return $this->logo_path
            || $this->favicon_path
            || $this->banner_light_path
            || $this->banner_dark_path;
    }
}
