<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\WorkoutPlan;
use App\Services\Plans\PlanFileStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Le schede del cliente collegato. Ogni ricerca parte dalle schede dell'utente stesso:
 * cambiare l'ID nell'indirizzo porta a un 404, mai alla scheda di un altro.
 */
class WorkoutPlanController extends Controller
{
    public function index(Request $request): View
    {
        $plans = $this->plans($request);
        $current = $plans->first(fn (WorkoutPlan $plan) => $plan->isCurrent());

        return view('client.plans.index', [
            'user' => $request->user(),
            'current' => $current,
            'currentFiles' => $current ? $this->files($current) : collect(),
            'history' => $plans->reject(fn (WorkoutPlan $plan) => $current && $plan->is($current))->values(),
        ]);
    }

    public function show(Request $request, string $plan): View
    {
        $plan = $this->find($request, $plan);

        return view('client.plans.show', [
            'plan' => $plan,
            'files' => $this->files($plan),
        ]);
    }

    public function download(Request $request, string $plan, string $file, PlanFileStorage $storage): StreamedResponse
    {
        $plan = $this->find($request, $plan);

        // Solo gli allegati della versione pubblicata, non quelli caricati in una bozza.
        abort_unless(in_array($file, $plan->publishedFileIds(), true), 404);

        return $storage->download($plan->files()->whereKey($file)->firstOrFail());
    }

    private function find(Request $request, string $id): WorkoutPlan
    {
        return $request->user()->workoutPlans()->published()->whereKey($id)->firstOrFail();
    }

    /**
     * Schede pubblicate, dalla più recente: per data di inizio, poi per data di pubblicazione.
     *
     * @return Collection<int, WorkoutPlan>
     */
    private function plans(Request $request): Collection
    {
        return $request->user()->workoutPlans()->published()->get()
            ->sortByDesc(fn (WorkoutPlan $plan) => ($plan->publishedStartsOn()?->format('Y-m-d') ?? '0000-00-00').'|'.$plan->published_at?->format('YmdHis'))
            ->values();
    }

    private function files(WorkoutPlan $plan): Collection
    {
        return $plan->files()->whereIn('id', $plan->publishedFileIds())->orderBy('created_at')->get();
    }
}
