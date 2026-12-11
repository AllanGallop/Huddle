<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PrivacyRetentionDecision extends Model
{
    protected $fillable = [
        'category',
        'subject_type',
        'subject_id',
        'decision',
        'justification',
        'reviewer_user_id',
    ];

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_user_id');
    }
}
