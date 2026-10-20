<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use Illuminate\Console\Command;

class PruneAuditLog extends Command
{
    protected $signature = 'uc:pulisci-registro';

    protected $description = 'Cancella le voci del registro attività più vecchie del periodo di conservazione (AUDIT_RETENTION_DAYS)';

    public function handle(): int
    {
        $days = max(30, (int) config('audit.retention_days'));

        $deleted = AuditLog::where('created_at', '<', now()->subDays($days))->delete();

        $this->info("Voci cancellate: {$deleted} (conservazione: {$days} giorni).");

        return self::SUCCESS;
    }
}
