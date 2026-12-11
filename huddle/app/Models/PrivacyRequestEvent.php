<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PrivacyRequestEvent extends Model
{
    protected $fillable = [
        'privacy_request_id',
        'actor_user_id',
        'event',
        'note',
    ];

    public function request(): BelongsTo
    {
        return $this->belongsTo(PrivacyRequest::class, 'privacy_request_id');
    }
}
