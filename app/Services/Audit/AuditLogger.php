<?php

namespace App\Services\Audit;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Registro di accessi e azioni degli amministratori: chi, cosa, quando.
 * Non si registrano mai password, token, codici o il contenuto delle schede.
 */
class AuditLogger
{
    public function log(string $event, ?Model $subject = null, ?string $label = null, ?User $actor = null): AuditLog
    {
        $actor ??= auth()->user();

        return AuditLog::create([
            'user_id' => $actor?->getKey(),
            'event' => $event,
            'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id' => $subject?->getKey() !== null ? (string) $subject->getKey() : null,
            'subject_label' => $label !== null ? Str::limit($label, 157) : null,
            'ip_address' => request()?->ip(),
        ]);
    }
}
