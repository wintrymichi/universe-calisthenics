<?php

namespace Tests;

use App\Models\User;
use App\Models\WorkoutPlan;
use App\Models\WorkoutPlanFile;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // I test non hanno bisogno dei file compilati da Vite né di un file .env.
        $this->withoutVite();

        if (blank(config('app.key'))) {
            config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        }

        // I lavori "dopo la risposta" (per esempio l'email con il link per la password) partono
        // subito: nei test l'applicazione resta la stessa tra le richieste e li rieseguirebbe.
        Bus::withoutDispatchingAfterResponses();
    }

    /**
     * Come in produzione, ogni richiesta parte senza gli oggetti "scoped" della richiesta precedente
     * (per esempio i contenuti già letti dal ContentRepository).
     */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        $this->app->forgetScopedInstances();

        return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
    }

    /**
     * Nome fisso: con un nome casuale (faker it_CH) l'amministratore può chiamarsi come un
     * cliente del test, per esempio "Rossi", e far fallire a caso un assertDontSee.
     */
    protected function admin(array $attributes = []): User
    {
        return User::factory()->admin()->create($attributes + ['first_name' => 'Amministratore', 'last_name' => 'Diprova']);
    }

    protected function client(array $attributes = []): User
    {
        return User::factory()->client()->create($attributes);
    }

    /**
     * Come dopo un accesso completo (password e codice 2FA) da parte di un amministratore.
     */
    protected function actingAsAdmin(?User $admin = null): User
    {
        $admin ??= $this->admin();
        $this->actingAs($admin);

        return $admin;
    }

    /**
     * Password appena confermata, per le azioni delicate protette da password.confirm.
     */
    protected function withConfirmedPassword(): static
    {
        return $this->withSession(['auth.password_confirmed_at' => time()]);
    }

    /**
     * Scheda di un cliente, pubblicata salvo indicazione contraria.
     */
    protected function planFor(User $client, array $data = [], bool $publish = true): WorkoutPlan
    {
        $plan = $client->workoutPlans()->create();
        $plan->saveDraft([
            'title' => 'Ottobre 2026',
            'starts_on' => null,
            'ends_on' => null,
            'trainer' => 'Patrick',
            'notes' => null,
            'pdf' => null,
            ...$data,
        ]);

        if ($publish) {
            $plan->publish(User::factory()->admin()->create());
        }

        return $plan->fresh();
    }

    /**
     * PDF salvato nel disco privato (da falsificare nel test con Storage::fake('local')).
     */
    protected function fileFor(WorkoutPlan $plan, string $contents = "%PDF-1.4\nprova\n"): WorkoutPlanFile
    {
        $id = strtolower((string) Str::ulid());
        $path = 'plans/'.$plan->getKey().'/'.$id.'.pdf';
        Storage::disk('local')->put($path, $contents);

        $file = new WorkoutPlanFile([
            'original_name' => 'scheda.pdf',
            'path' => $path,
            'mime' => 'application/pdf',
            'size' => strlen($contents),
        ]);
        $file->id = $id;
        $plan->files()->save($file);

        return $file;
    }
}
