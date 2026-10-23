<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_creating_an_admin_requires_the_password_again(): void
    {
        $this->actingAsAdmin();

        $this->get(route('admin.admins.create'))->assertRedirect(route('password.confirm'));

        $this->withConfirmedPassword()->post(route('admin.admins.store'), [
            'first_name' => 'Stefano',
            'last_name' => 'Prova',
            'email' => 'stefano@example.test',
        ])->assertRedirect(route('admin.admins.index'));

        $new = User::where('email', 'stefano@example.test')->sole();
        $this->assertTrue($new->isAdmin());
        $this->assertTrue($new->must_change_password);
        $this->assertFalse($new->hasConfirmedTwoFactor());
    }

    public function test_password_confirmation_checks_the_real_password(): void
    {
        $this->actingAsAdmin($this->admin(['password' => 'password-admin-lunga-1']));

        $this->post(route('password.confirm.store'), ['password' => 'sbagliata-sbagliata'])
            ->assertSessionHasErrors('password');
        $this->post(route('password.confirm.store'), ['password' => 'password-admin-lunga-1'])
            ->assertSessionHasNoErrors();
    }

    public function test_an_admin_cannot_lock_themselves_out(): void
    {
        $admin = $this->actingAsAdmin();

        $this->withConfirmedPassword()->post(route('admin.admins.status', $admin))->assertSessionHasErrors('admin');
        $this->withConfirmedPassword()->post(route('admin.admins.two-factor', $admin))->assertSessionHasErrors('admin');

        $this->assertTrue($admin->fresh()->is_active);
        $this->assertTrue($admin->fresh()->hasConfirmedTwoFactor());
    }

    public function test_deactivated_admin_loses_access_immediately(): void
    {
        $other = $this->admin();
        $this->actingAsAdmin();

        $this->withConfirmedPassword()->post(route('admin.admins.status', $other))->assertRedirect();
        $this->assertFalse($other->fresh()->is_active);

        $this->actingAs($other->fresh())->get('/gestione')->assertRedirect(route('login'));
    }

    public function test_temporary_password_for_another_admin_also_resets_the_session(): void
    {
        $other = $this->admin();
        $this->actingAsAdmin();

        $this->withConfirmedPassword()->post(route('admin.admins.password', $other))->assertRedirect();

        $this->assertTrue($other->fresh()->must_change_password);
    }

    public function test_resetting_the_2fa_of_another_admin_also_replaces_their_password(): void
    {
        $other = $this->admin(['password' => 'password-che-qualcuno-sa-1']);
        $this->actingAsAdmin();

        $this->withConfirmedPassword()->post(route('admin.admins.two-factor', $other))
            ->assertRedirect(route('admin.admins.index'))
            ->assertSessionHas('temporary_password');

        $other->refresh();
        $this->assertFalse($other->hasConfirmedTwoFactor());
        $this->assertTrue($other->must_change_password);
        // Con la vecchia password non si può più entrare a collegare un altro telefono.
        $this->assertFalse(Hash::check('password-che-qualcuno-sa-1', $other->password));
        $this->assertTrue(Hash::check(session('temporary_password'), $other->password));
    }

    public function test_clients_cannot_be_promoted_through_the_admin_pages(): void
    {
        $client = $this->client();
        $this->actingAsAdmin();

        $this->withConfirmedPassword()->post(route('admin.admins.status', $client))->assertNotFound();
        $this->withConfirmedPassword()->post(route('admin.admins.password', $client))->assertNotFound();
        $this->assertSame(User::ROLE_CLIENT, $client->fresh()->role);
    }

    public function test_phone_menu_names_the_open_section(): void
    {
        $this->actingAsAdmin();

        $this->get(route('admin.clients.index'))
            ->assertOk()
            ->assertSee('<span class="admin-menu__current">Clienti e schede</span>', false)
            ->assertSee('aria-current="page"', false);

        $this->get(route('admin.collections.index', 'orari'))
            ->assertSee('<span class="admin-menu__current">Orari dei corsi</span>', false);
    }
}
