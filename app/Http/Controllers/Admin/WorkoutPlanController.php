<?php

namespace App\Http\Controllers\Admin;

use App\Content\Blueprints;
use App\Content\FormSchema;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\WorkoutPlan;
use App\Models\WorkoutPlanFile;
use App\Models\WorkoutPlanRevision;
use App\Services\Audit\AuditLogger;
use App\Services\Plans\PlanFileStorage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Schede dei clienti: l'allenatore carica un PDF con titolo e periodo. Si lavora su una bozza;
 * il cliente vede la scheda solo dopo la pubblicazione (subito, se alla creazione si lascia la spunta).
 */
class WorkoutPlanController extends Controller
{
    public function __construct(private AuditLogger $audit, private PlanFileStorage $files) {}

    public function create(User $client): View
    {
        return view('admin.plans.create', ['client' => $client]);
    }

    public function store(Request $request, User $client): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'starts_on' => ['nullable', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', ...($request->filled('starts_on') ? ['after_or_equal:starts_on'] : [])],
            'notes' => ['nullable', 'string', 'max:2000'],
            'pdf' => PlanFileStorage::rules(),
            'publish' => ['nullable', 'boolean'],
        ], PlanFileStorage::messages(), ['title' => 'titolo', 'starts_on' => 'valida dal', 'ends_on' => 'valida fino al', 'notes' => 'note', 'pdf' => 'PDF']);

        // Se il PDF non passa i controlli, la scheda non viene creata; se qualcosa va storto dopo, il file salvato si toglie.
        $plan = DB::transaction(function () use ($request, $client, $data) {
            $plan = $client->workoutPlans()->create();

            try {
                $file = $this->files->store($plan, $request->file('pdf'), $request->user());
                $plan->saveDraft([
                    'title' => $data['title'],
                    'starts_on' => $data['starts_on'] ?? null,
                    'ends_on' => $data['ends_on'] ?? null,
                    'trainer' => $request->user()->first_name,
                    'notes' => ($data['notes'] ?? null) ?: null,
                    'pdf' => $file->getKey(),
                ], $request->user());
            } catch (\Throwable $e) {
                $this->files->deleteFor($plan);

                throw $e;
            }

            return $plan;
        });

        $this->audit->log('plan.created', $plan, $this->label($plan, $client));

        if ($request->boolean('publish')) {
            $plan->publish($request->user());
            $this->audit->log('plan.published', $plan, $this->label($plan, $client));

            return redirect()->route('admin.clients.show', $client)
                ->with('status', 'Scheda caricata e pubblicata: '.$client->first_name.' la vede nella sua area.');
        }

        return redirect()->route('admin.plans.edit', [$client, $plan])
            ->with('status', 'Scheda salvata come bozza. '.$client->first_name.' la vedrà dopo la pubblicazione.');
    }

    public function edit(User $client, WorkoutPlan $workoutPlan): View
    {
        $values = $workoutPlan->working();

        return view('admin.plans.edit', [
            'client' => $client,
            'plan' => $workoutPlan,
            'fields' => Blueprints::workoutPlan(),
            'values' => $values,
            'pdf' => $this->pdf($workoutPlan, $workoutPlan->workingPdfId()),
            'clients' => User::clients()->where('is_active', true)->orderBy('last_name')->orderBy('first_name')->get(['id', 'first_name', 'last_name']),
        ]);
    }

    public function update(Request $request, User $client, WorkoutPlan $workoutPlan, FormSchema $schema): RedirectResponse
    {
        $request->validate(['pdf' => PlanFileStorage::rules(false)], PlanFileStorage::messages(), ['pdf' => 'PDF']);

        $extra = $request->filled('data.starts_on')
            ? ['data.ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:data.starts_on']]
            : [];

        $values = $schema->validate($request, Blueprints::workoutPlan(), $extra);
        $values['pdf'] = $workoutPlan->workingPdfId();

        if ($request->hasFile('pdf')) {
            $file = $this->files->store($workoutPlan, $request->file('pdf'), $request->user());
            $values['pdf'] = $file->getKey();
            $this->audit->log('plan.file_uploaded', $workoutPlan, $this->label($workoutPlan, $client).': '.$file->original_name);
        }

        $workoutPlan->saveDraft($values, $request->user());
        // Il PDF sostituito in una bozza non serve più, se nessuna versione pubblicata lo usa.
        $this->files->prune($workoutPlan);
        $this->audit->log('plan.updated', $workoutPlan, $this->label($workoutPlan, $client));

        return redirect()->route('admin.plans.edit', [$client, $workoutPlan])
            ->with('status', 'Bozza salvata. Il cliente la vedrà dopo la pubblicazione.');
    }

    /**
     * La scheda come la vedrà il cliente dopo la pubblicazione. La copia non viene mai salvata.
     */
    public function preview(User $client, WorkoutPlan $workoutPlan): View
    {
        $data = $workoutPlan->working();
        $preview = (clone $workoutPlan)->forceFill([
            'published' => $data,
            'published_at' => $workoutPlan->draft_updated_at ?? $workoutPlan->published_at ?? now(),
        ]);

        return view('admin.plans.preview', [
            'client' => $client,
            'plan' => $workoutPlan,
            'preview' => $preview,
            'pdf' => $this->pdf($workoutPlan, $workoutPlan->workingPdfId()),
        ]);
    }

    public function publish(Request $request, User $client, WorkoutPlan $workoutPlan): RedirectResponse
    {
        if (! $workoutPlan->hasDraft()) {
            return back()->with('status', 'Non ci sono modifiche da pubblicare.');
        }

        if (! $this->pdf($workoutPlan, $workoutPlan->workingPdfId())) {
            return back()->withErrors(['pdf' => 'Carica il PDF della scheda prima di pubblicarla.']);
        }

        $workoutPlan->publish($request->user());
        $this->files->prune($workoutPlan);
        $this->audit->log('plan.published', $workoutPlan, $this->label($workoutPlan, $client));

        return redirect()->route('admin.plans.edit', [$client, $workoutPlan])
            ->with('status', 'Scheda pubblicata: il cliente la vede nella sua area.');
    }

    public function discard(User $client, WorkoutPlan $workoutPlan): RedirectResponse
    {
        if (! $workoutPlan->isPublished()) {
            return back()->withErrors(['draft' => 'La scheda non è mai stata pubblicata: se non serve, eliminala.']);
        }

        $workoutPlan->discardDraft();
        $this->files->prune($workoutPlan);
        $this->audit->log('plan.discarded', $workoutPlan, $this->label($workoutPlan, $client));

        return redirect()->route('admin.plans.edit', [$client, $workoutPlan])
            ->with('status', 'Modifiche scartate: resta la versione pubblicata.');
    }

    /**
     * Copia la scheda come nuova bozza, per lo stesso cliente o per un altro, con una copia del PDF.
     */
    public function duplicate(Request $request, User $client, WorkoutPlan $workoutPlan): RedirectResponse
    {
        $targetId = $request->validate([
            'client_id' => ['nullable', 'string', Rule::exists('users', 'id')->where('role', User::ROLE_CLIENT)],
        ], [], ['client_id' => 'cliente'])['client_id'] ?? $client->getKey();

        $target = User::clients()->findOrFail($targetId);
        $data = $workoutPlan->working();
        $data['title'] = trim(($data['title'] ?? 'Scheda').' (copia)');
        $data['starts_on'] = null;
        $data['ends_on'] = null;
        unset($data['files'], $data['days']);

        $copy = DB::transaction(function () use ($request, $target, $workoutPlan, $data) {
            $copy = $target->workoutPlans()->create();
            $pdf = $this->pdf($workoutPlan, $workoutPlan->workingPdfId());
            $data['pdf'] = $pdf ? $this->files->copy($pdf, $copy, $request->user())->getKey() : null;
            $copy->saveDraft($data, $request->user());

            return $copy;
        });
        $this->audit->log('plan.created', $copy, $this->label($copy, $target));

        return redirect()->route('admin.plans.edit', [$target, $copy])
            ->with('status', 'Copia creata come bozza per '.$target->fullName().'. Cambia titolo e date, poi pubblicala.');
    }

    public function revisions(User $client, WorkoutPlan $workoutPlan): View
    {
        return view('admin.plans.revisions', [
            'client' => $client,
            'plan' => $workoutPlan,
            'revisions' => $workoutPlan->revisions()->with('publisher')->paginate(20),
        ]);
    }

    public function restore(Request $request, User $client, WorkoutPlan $workoutPlan, WorkoutPlanRevision $revision): RedirectResponse
    {
        $workoutPlan->restoreRevision($revision, $request->user());
        $this->audit->log('plan.restored', $workoutPlan, $this->label($workoutPlan, $client));

        return redirect()->route('admin.plans.edit', [$client, $workoutPlan])
            ->with('status', 'La versione del '.$revision->published_at->timezone(config('app.timezone'))->format('d.m.Y H:i').' è ora la bozza. Controllala e pubblicala.');
    }

    public function destroy(User $client, WorkoutPlan $workoutPlan): RedirectResponse
    {
        $label = $this->label($workoutPlan, $client);

        $this->files->deleteFor($workoutPlan);
        $workoutPlan->delete();
        $this->audit->log('plan.deleted', null, $label, client: $client);

        return redirect()->route('admin.clients.show', $client)->with('status', 'Scheda eliminata.');
    }

    private function pdf(WorkoutPlan $plan, ?string $id): ?WorkoutPlanFile
    {
        return $id ? $plan->files()->whereKey($id)->first() : null;
    }

    private function label(WorkoutPlan $plan, User $client): string
    {
        return '«'.$plan->title().'» di '.$client->fullName();
    }
}
