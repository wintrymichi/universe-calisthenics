<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ConsoleCommandsTest extends TestCase
{
    use RefreshDatabase;

    public function test_first_admin_is_created_from_the_command_line(): void
    {
        $this->artisan('uc:crea-admin', ['--nome' => 'Michele', '--cognome' => 'Prova', '--email' => 'Michele@Example.test'])
            ->expectsOutputToContain('Password temporanea:')
            ->assertSuccessful();

        $admin = User::where('email', 'michele@example.test')->sole();
        $this->assertTrue($admin->isAdmin());
        $this->assertTrue($admin->must_change_password);
        $this->assertFalse($admin->hasConfirmedTwoFactor());
        $this->assertTrue(AuditLog::where('event', 'admin.created')->exists());
    }

    public function test_command_refuses_an_email_already_in_use(): void
    {
        $this->client(['email' => 'lara@example.test']);

        $this->artisan('uc:crea-admin', ['--nome' => 'Lara', '--cognome' => 'Prova', '--email' => 'lara@example.test'])
            ->assertFailed();

        $this->assertSame(1, User::count());
    }

    public function test_locked_out_admin_can_be_unlocked_from_the_server(): void
    {
        $admin = $this->admin(['email' => 'michele@example.test']);

        $this->artisan('uc:sblocca-admin', ['email' => 'michele@example.test'])
            ->expectsConfirmation('Azzerare la 2FA e la password di '.$admin->fullName().'?', 'yes')
            ->assertSuccessful();

        $admin->refresh();
        $this->assertFalse($admin->hasConfirmedTwoFactor());
        $this->assertTrue($admin->must_change_password);
    }

    public function test_unlocking_an_admin_also_lifts_the_block_on_login_attempts(): void
    {
        $admin = $this->admin(['email' => 'michele@example.test']);

        for ($i = 0; $i < 10; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.'.($i + 1)])
                ->post('/accedi', ['email' => 'michele@example.test', 'password' => 'sbagliata-'.$i]);
        }

        $this->artisan('uc:sblocca-admin', ['email' => 'michele@example.test'])
            ->expectsConfirmation('Azzerare la 2FA e la password di '.$admin->fullName().'?', 'yes')
            ->assertSuccessful();

        // Come se avesse ricevuto la password temporanea mostrata dal comando.
        $admin->forceFill(['password' => 'password-temporanea-1'])->save();

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.1'])
            ->post('/accedi', ['email' => 'michele@example.test', 'password' => 'password-temporanea-1']);
        $this->assertAuthenticated();
    }

    public function test_old_activity_log_entries_are_pruned(): void
    {
        config(['audit.retention_days' => 365]);
        $old = AuditLog::create(['event' => 'login.success']);
        $old->forceFill(['created_at' => now()->subDays(400)])->save();
        $recent = AuditLog::create(['event' => 'login.success']);

        $this->artisan('uc:pulisci-registro')->assertSuccessful();

        $this->assertModelMissing($old);
        $this->assertModelExists($recent);
    }

    public function test_setup_check_fails_on_an_unsafe_configuration(): void
    {
        config(['app.debug' => true, 'session.secure' => false, 'mail.from.address' => null, 'backup.backup.password' => null]);
        $this->app['env'] = 'production';

        $this->artisan('uc:controlla')->assertFailed();
    }

    public function test_setup_check_reports_whether_the_scheduler_runs(): void
    {
        $file = storage_path('framework/schedule-ultimo-giro');
        @unlink($file);

        $this->artisan('uc:controlla')->expectsOutputToContain('nessun giro registrato');

        $event = collect(app(Schedule::class)->events())->firstWhere('description', 'uc:segnale-cron');
        $this->assertNotNull($event);
        $this->assertTrue($event->evenInMaintenanceMode);
        $event->run($this->app);
        $this->assertFileExists($file);

        $this->artisan('uc:controlla')->doesntExpectOutputToContain('nessun giro registrato');

        @unlink($file);
    }

    public function test_maintenance_page_waits_for_the_opening_until_the_site_is_opened(): void
    {
        $flag = storage_path('framework/apertura');
        $this->artisan('down', ['--secret' => 'segreto-di-prova'])->assertSuccessful();

        try {
            touch($flag);
            $this->get('/')->assertStatus(503)
                ->assertSee('Il nuovo sito arriva a breve')
                ->assertDontSee('Errore 503');

            unlink($flag);
            $this->get('/')->assertStatus(503)->assertSee('Sito in manutenzione');

            // Il link segreto lascia entrare chi carica foto e testi.
            $this->get('/segreto-di-prova')->assertRedirect('/');
        } finally {
            @unlink($flag);
            $this->artisan('up');
        }

        $this->get('/up')->assertOk();
    }
}
