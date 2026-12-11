<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MemberImport extends Model
{
    protected $fillable = [
        'user_id',
        'original_filename',
        'stored_path',
        'status',
        'date_format',
        'column_map',
        'options',
        'summary',
        'overwrite_blanks',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'column_map' => 'array',
            'options' => 'array',
            'summary' => 'array',
            'overwrite_blanks' => 'boolean',
            'expires_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
