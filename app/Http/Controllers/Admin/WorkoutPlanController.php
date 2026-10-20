<?php

namespace App\Http\Controllers\Admin;

use App\Content\Blueprints;
use App\Content\FormSchema;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\WorkoutPlan;
use App\Models\WorkoutPlanRevision;
use App\Services\Audit\AuditLogger;
use App\Services\Plans\PlanFileStorage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Schede dei clienti. Si lavora su una bozza; il cliente vede la scheda solo dopo la pubblicazione.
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
        ], [], ['title' => 'titolo', 'starts_on' => 'valida dal', 'ends_on' => 'valida fino al']);

        $plan = $client->workoutPlans()->create();
        $plan->saveDraft([
            'title' => $data['title'],
            'starts_on' => $data['starts_on'] ?? null,
            'ends_on' => $data['ends_on'] ?? null,
            'trainer' => $request->user()->first_name,
            'notes' => null,
            'days' => [],
            'files' => [],
        ], $request->user());

        $this->audit->log('plan.created', $plan, $this->label($plan, $client));

        return redirect()->route('admin.plans.edit', [$client, $plan]);
    }

    public function edit(User $client, WorkoutPlan $workoutPlan): View
    {
        $values = $workoutPlan->working();

        return view('admin.plans.edit', [
            'client' => $client,
            'plan' => $workoutPlan,
            'fields' => Blueprints::workoutPlan(),
            'values' => $values,
            'files' => $workoutPlan->files()->orderBy('created_at')->get(),
            'selectedFiles' => (array) ($values['files'] ?? []),
            'clients' => User::clients()->where('is_active', true)->orderBy('last_name')->orderBy('first_name')->get(['id', 'first_name', 'last_name']),
        ]);
    }

    public function update(Request $request, User $client, WorkoutPlan $workoutPlan, FormSchema $schema): RedirectResponse
    {
        $request->validate(['new_file' => PlanFileStorage::rules(false)], [
            'new_file.extensions' => 'Si possono caricare solo PDF, file Excel (.xlsx) e foto (JPG, PNG, WebP).',
        ], ['new_file' => 'allegato']);

        $extra = $request->filled('data.starts_on')
            ? ['data.ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:data.starts_on']]
            : [];

        $values = $schema->validate($request, Blueprints::workoutPlan(), $extra);

        // Solo gli allegati di questa scheda; quelli spuntati saranno visibili al cliente dopo la pubblicazione.
        $selected = array_filter((array) $request->input('files', []), 'is_string');
        $values['files'] = $workoutPlan->files()->whereIn('id', $selected)->orderBy('created_at')->pluck('id')->all();

        if ($request->hasFile('new_file')) {
            if ($workoutPlan->files()->count() >= PlanFileStorage::MAX_FILES) {
                return back()->withInput()->withErrors(['new_file' => 'Una scheda può avere al massimo '.PlanFileStorage::MAX_FILES.' allegati.']);
            }

            $file = $this->files->store($workoutPlan, $request->file('new_file'), $request->user());
            $values['files'][] = $file->getKey();
            $this->audit->log('plan.file_uploaded', $workoutPlan, $this->label($workoutPlan, $client).': '.$file->original_name);
        }

        $workoutPlan->saveDraft($values, $request->user());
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
            'files' => $workoutPlan->files()->whereIn('id', (array) ($data['files'] ?? []))->orderBy('created_at')->get(),
        ]);
    }

    public function publish(Request $request, User $client, WorkoutPlan $workoutPlan): RedirectResponse
    {
        if (! $workoutPlan->hasDraft()) {
            return back()->with('status', 'Non ci sono modifiche da pubblicare.');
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
     * Copia la scheda come nuova bozza, per lo stesso cliente o per un altro. Gli allegati non vengono copiati.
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
        $data['files'] = [];

        $copy = $target->workoutPlans()->create();
        $copy->saveDraft($data, $request->user());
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

    private function label(WorkoutPlan $plan, User $client): string
    {
        return '«'.$plan->title().'» di '.$client->fullName();
    }
}
