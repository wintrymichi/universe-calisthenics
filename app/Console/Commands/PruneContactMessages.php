<?php

namespace App\Console\Commands;

use App\Models\ContactMessage;
use Illuminate\Console\Command;

class PruneContactMessages extends Command
{
    protected $signature = 'uc:pulisci-messaggi';

    protected $description = 'Cancella i messaggi del modulo di contatto più vecchi del periodo di conservazione (CONTACT_RETENTION_MONTHS)';

    public function handle(): int
    {
        $months = max(1, (int) config('contact.retention_months'));

        $deleted = ContactMessage::where('created_at', '<', now()->subMonths($months))->delete();

        $this->info("Messaggi cancellati: {$deleted} (conservazione: {$months} mesi).");

        return self::SUCCESS;
    }
}
