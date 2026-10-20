<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\WorkoutPlan;
use App\Models\WorkoutPlanFile;
use App\Services\Plans\PlanFileStorage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Download di un allegato dal pannello. Le rotte annidate verificano che l'allegato sia della scheda
 * e la scheda del cliente indicato.
 */
class WorkoutPlanFileController extends Controller
{
    public function show(User $client, WorkoutPlan $workoutPlan, WorkoutPlanFile $file, PlanFileStorage $storage): StreamedResponse
    {
        return $storage->download($file);
    }
}
