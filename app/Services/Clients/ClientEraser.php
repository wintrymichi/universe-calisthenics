<?php

namespace App\Services\Clients;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Plans\PlanFileStorage;
use Illuminate\Support\Facades\DB;

/**
 * Cancellazione definitiva di un cliente (diritto all'oblio): account, schede, versioni,
 * allegati, sessioni e token. Nel registro restano gli eventi, ma senza nome e senza IP.
 */
class ClientEraser
{
    public function __construct(
        private PlanFileStorage $files,
        private AuditLogger $audit,
    ) {}

    public function erase(User $client, User $by): void
    {
        abort_unless($client->isClient(), 403);

        $planIds = $client->workoutPlans()->pluck('id')->all();

        DB::transaction(function () use ($client, $planIds) {
            AuditLog::query()
                ->where('user_id', $client->getKey())
                ->orWhereIn('subject_id', [$client->getKey(), ...$planIds])
                ->update(['subject_label' => 'Cliente eliminato', 'ip_address' => null]);

            DB::table('sessions')->where('user_id', $client->getKey())->delete();
            DB::table('password_reset_tokens')->where('email', $client->email)->delete();

            $client->workoutPlans()->each(fn ($plan) => $plan->delete());
            $client->delete();
        });

        foreach ($planIds as $planId) {
            $this->files->deleteFor($planId);
        }

        $this->audit->log('client.deleted', null, 'Cliente eliminato', $by);
    }
}
