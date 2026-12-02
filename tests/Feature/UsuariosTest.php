<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\SeguimientoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UsuariosTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
        $this->actingAs($this->admin);
    }

    public function test_crear_usuario(): void
    {
        $this->post('/usuarios', [
            'name' => 'Lucía Ramos', 'email' => 'lucia@interkambio.test', 'rol' => 'vendedor',
            'password' => 'secreta123', 'password_confirmation' => 'secreta123',
        ])->assertRedirect('/usuarios')->assertSessionHas('ok');

        $u = User::where('email', 'lucia@interkambio.test')->firstOrFail();
        $this->assertFalse($u->esAdmin());
        $this->assertTrue(Hash::check('secreta123', $u->password));
    }

    public function test_validaciones_de_usuario(): void
    {
        $this->from('/usuarios/nuevo')->post('/usuarios', [
            'name' => '', 'email' => $this->admin->email, 'rol' => 'jefe', 'password' => '123', 'password_confirmation' => '456',
        ])->assertRedirect('/usuarios/nuevo')->assertSessionHasErrors(['name', 'email', 'rol', 'password']);
    }

    public function test_editar_usuario_sin_cambiar_contrasena(): void
    {
        $u = User::factory()->create(['password' => 'original123']);

        $this->put("/usuarios/{$u->id}", ['name' => 'Nuevo nombre', 'email' => $u->email, 'rol' => 'admin'])
            ->assertRedirect('/usuarios');

        $u->refresh();
        $this->assertSame('Nuevo nombre', $u->name);
        $this->assertTrue($u->esAdmin());
        $this->assertTrue(Hash::check('original123', $u->password));
    }

    public function test_eliminar_usuario_deja_sus_prospectos_sin_responsable(): void
    {
        $u = User::factory()->create();
        $p = app(SeguimientoService::class)->crearProspecto(['nombre' => 'X', 'servicio' => 'seo', 'telefono' => '911', 'responsable_id' => $u->id]);

        $this->delete("/usuarios/{$u->id}")->assertRedirect('/usuarios');

        $this->assertNull(User::find($u->id));
        $this->assertNull($p->fresh()->responsable_id);
    }

    public function test_admin_no_puede_eliminarse_ni_quitarse_el_rol(): void
    {
        $this->from('/usuarios')->delete("/usuarios/{$this->admin->id}")->assertRedirect('/usuarios')->assertSessionHas('error');
        $this->from("/usuarios/{$this->admin->id}/editar")
            ->put("/usuarios/{$this->admin->id}", ['name' => 'Yo', 'email' => $this->admin->email, 'rol' => 'vendedor'])
            ->assertSessionHas('error');

        $this->assertTrue($this->admin->fresh()->esAdmin());
    }
}
