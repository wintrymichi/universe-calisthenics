<?php

namespace App\Services\Audit;

use App\Models\AuditLog;
use App\Models\Membership;
use App\Models\User;
use App\Models\WorkoutPlan;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Registro di accessi e azioni degli amministratori: chi, cosa, quando.
 * Non si registrano mai password, token, codici o il contenuto delle schede.
 */
class AuditLogger
{
    /**
     * @param  ?User  $client  il cliente a cui si riferisce l'evento; serve solo quando l'oggetto non esiste più
     */
    public function log(string $event, ?Model $subject = null, ?string $label = null, ?User $actor = null, ?User $client = null): AuditLog
    {
        $actor ??= auth()->user();
        $clientId = $client?->getKey() ?? match (true) {
            $subject instanceof User && $subject->isClient() => $subject->getKey(),
            $subject instanceof WorkoutPlan, $subject instanceof Membership => $subject->client_id,
            default => null,
        };

        return AuditLog::create([
            'user_id' => $actor?->getKey(),
            'client_id' => $clientId,
            'event' => $event,
            'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id' => $subject?->getKey() !== null ? (string) $subject->getKey() : null,
            'subject_label' => $label !== null ? Str::limit($label, 157) : null,
            'ip_address' => request()?->ip(),
        ]);
    }
}
