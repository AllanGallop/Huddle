<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MembershipDocument extends Model
{
    protected $fillable = [
        'document_key',
        'version',
        'title',
        'body',
        'url',
        'required_for_renewal',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'required_for_renewal' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function acknowledgements(): HasMany
    {
        return $this->hasMany(MemberAcknowledgement::class);
    }
}
