<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\Membership;
use App\Models\WorkoutPlan;
use App\Models\WorkoutPlanFile;
use App\Services\Plans\PlanFileStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * L'area del cliente collegato: il suo abbonamento e le sue schede. Ogni ricerca parte dalle schede dell'utente stesso:
 * cambiare l'ID nell'indirizzo porta a un 404, mai alla scheda di un altro.
 */
class WorkoutPlanController extends Controller
{
    public function index(Request $request): View
    {
        $plans = $this->plans($request);
        $current = $plans->first(fn (WorkoutPlan $plan) => $plan->isCurrent());

        $memberships = $request->user()->memberships()->with('entries')->get();
        $membership = Membership::pickCurrent($memberships);

        return view('client.plans.index', [
            'user' => $request->user(),
            'membership' => $membership,
            'nextMembership' => $membership ? $memberships
                ->filter(fn (Membership $next) => $next->starts_on->gt($membership->starts_on))
                ->sortBy(fn (Membership $next) => $next->starts_on->format('Y-m-d'))
                ->first() : null,
            'current' => $current,
            'currentPdf' => $current ? $this->pdfFile($current) : null,
            'history' => $plans->reject(fn (WorkoutPlan $plan) => $current && $plan->is($current))->values(),
        ]);
    }

    public function show(Request $request, string $plan): View
    {
        $plan = $this->find($request, $plan);

        return view('client.plans.show', [
            'plan' => $plan,
            'pdf' => $this->pdfFile($plan),
        ]);
    }

    /**
     * Il PDF della versione pubblicata: lo legge il visualizzatore nella pagina e lo scarica il pulsante.
     */
    public function pdf(Request $request, string $plan, PlanFileStorage $storage): StreamedResponse
    {
        $file = $this->pdfFile($this->find($request, $plan));
        abort_unless($file, 404);

        return $storage->download($file);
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

    private function pdfFile(WorkoutPlan $plan): ?WorkoutPlanFile
    {
        $id = $plan->publishedPdfId();

        return $id ? $plan->files()->whereKey($id)->first() : null;
    }
}
