<?php

namespace App\Services;

use App\Models\AuditEvent;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class AuditLogger
{
    /**
     * @param  array<string, mixed>  $context
     */
    public function record(?User $actor, string $action, ?Model $subject = null, array $context = []): AuditEvent
    {
        unset(
            $context['date_of_birth'],
            $context['dob'],
            $context['token'],
            $context['code'],
            $context['password'],
            $context['email'],
            $context['telephone'],
            $context['address'],
        );

        return AuditEvent::query()->create([
            'actor_user_id' => $actor?->id,
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'context' => $context === [] ? null : $context,
            'created_at' => now(),
        ]);
    }
}
