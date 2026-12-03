<?php

namespace Tests\Feature;

use App\Models\Prospecto;
use App\Models\User;
use App\Services\SeguimientoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Admin ve todo y gestiona usuarios; el vendedor ve y edita los suyos y los no asignados. */
class PermisosTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $ana;

    private User $beto;

    private Prospecto $deAna;

    private Prospecto $deBeto;

    private Prospecto $sinAsignar;

    protected function setUp(): void
    {
        parent::setUp();
        $svc = app(SeguimientoService::class);
        $this->admin = User::factory()->admin()->create();
        $this->ana = User::factory()->create(['name' => 'Ana']);
        $this->beto = User::factory()->create(['name' => 'Beto']);
        $this->deAna = $svc->crearProspecto(['nombre' => 'Cliente de Ana', 'servicio' => 'seo', 'telefono' => '911111111', 'responsable_id' => $this->ana->id]);
        $this->deBeto = $svc->crearProspecto(['nombre' => 'Cliente de Beto', 'servicio' => 'seo', 'telefono' => '922222222', 'responsable_id' => $this->beto->id]);
        $this->sinAsignar = $svc->crearProspecto(['nombre' => 'Cliente libre', 'servicio' => 'seo', 'telefono' => '933333333']);
    }

    public function test_vendedor_no_ve_los_prospectos_de_otro(): void
    {
        $this->actingAs($this->ana);

        $this->get('/prospectos')->assertOk()->assertSee('Cliente de Ana')->assertSee('Cliente libre')->assertDontSee('Cliente de Beto');
        $this->get('/')->assertDontSee('Cliente de Beto');
        $this->get("/prospectos/{$this->deAna->id}")->assertOk();
        $this->get("/prospectos/{$this->sinAsignar->id}")->assertOk();
        $this->get("/prospectos/{$this->deBeto->id}")->assertForbidden();
        $this->get("/prospectos/{$this->deBeto->id}/editar")->assertForbidden();
        $this->assertStringNotContainsString('Cliente de Beto', $this->get('/prospectos/exportar')->streamedContent());
    }

    public function test_vendedor_no_puede_modificar_prospectos_de_otro(): void
    {
        $this->actingAs($this->ana);
        $id = $this->deBeto->id;

        $this->post("/prospectos/{$id}/contactos", ['medio' => 'llamada', 'resumen' => 'x'])->assertForbidden();
        $this->patch("/prospectos/{$id}/reprogramar", ['proximo_seguimiento' => today()->addDays(5)->toDateString()])->assertForbidden();
        $this->patch("/prospectos/{$id}/perdido", ['motivo' => 'x'])->assertForbidden();
        $this->put("/prospectos/{$id}", ['nombre' => 'Hack', 'servicio' => 'seo', 'telefono' => '922222222'])->assertForbidden();
        $this->delete("/prospectos/{$id}")->assertForbidden();

        $this->assertSame(0, $this->deBeto->contactos()->count());
        $this->assertSame('Cliente de Beto', $this->deBeto->fresh()->nombre);
    }

    public function test_vendedor_puede_trabajar_los_no_asignados_pero_no_eliminar_ni_reasignar(): void
    {
        $this->actingAs($this->ana);

        $this->post("/prospectos/{$this->sinAsignar->id}/contactos", ['_form' => 'contacto', 'medio' => 'llamada', 'resumen' => 'Hola'])
            ->assertSessionHas('ok');
        $this->delete("/prospectos/{$this->deAna->id}")->assertForbidden();

        // aunque envíe responsable_id, el vendedor no reasigna
        $this->put("/prospectos/{$this->deAna->id}", ['nombre' => 'Cliente de Ana', 'servicio' => 'seo',
            'telefono' => '911111111', 'responsable_id' => $this->beto->id])->assertRedirect();
        $this->assertSame($this->ana->id, $this->deAna->fresh()->responsable_id);
        $this->post('/prospectos', ['nombre' => 'Nuevo', 'servicio' => 'seo', 'telefono' => '944444444', 'responsable_id' => $this->beto->id]);
        $this->assertSame($this->ana->id, Prospecto::where('nombre', 'Nuevo')->value('responsable_id'));
    }

    public function test_admin_ve_y_edita_todo_y_puede_asignar(): void
    {
        $this->actingAs($this->admin);

        $this->get('/prospectos')->assertSee('Cliente de Ana')->assertSee('Cliente de Beto')->assertSee('Cliente libre');
        $this->get("/prospectos/{$this->deBeto->id}")->assertOk();
        $this->put("/prospectos/{$this->sinAsignar->id}", ['nombre' => 'Cliente libre', 'servicio' => 'seo',
            'telefono' => '933333333', 'responsable_id' => $this->beto->id])->assertRedirect();
        $this->assertSame($this->beto->id, $this->sinAsignar->fresh()->responsable_id);

        $this->post('/prospectos', ['nombre' => 'Sin dueño', 'servicio' => 'seo', 'telefono' => '955555555'])->assertRedirect();
        $this->assertNull(Prospecto::where('nombre', 'Sin dueño')->value('responsable_id'));

        $this->delete("/prospectos/{$this->deAna->id}")->assertRedirect('/prospectos');
        $this->assertNull(Prospecto::find($this->deAna->id));
    }

    public function test_filtro_por_responsable(): void
    {
        $this->actingAs($this->admin);
        $this->get("/prospectos?responsable={$this->beto->id}")->assertSee('Cliente de Beto')->assertDontSee('Cliente de Ana');
        $this->get('/prospectos?responsable=sin')->assertSee('Cliente libre')->assertDontSee('Cliente de Beto');
    }

    public function test_solo_el_admin_gestiona_usuarios(): void
    {
        $this->actingAs($this->ana);
        $this->get('/usuarios')->assertForbidden();
        $this->get('/usuarios/nuevo')->assertForbidden();
        $this->post('/usuarios', ['name' => 'X', 'email' => 'x@x.pe', 'rol' => 'admin', 'password' => 'secreta123', 'password_confirmation' => 'secreta123'])
            ->assertForbidden();
        $this->put("/usuarios/{$this->ana->id}", ['name' => 'Ana', 'email' => $this->ana->email, 'rol' => 'admin'])->assertForbidden();
        $this->delete("/usuarios/{$this->beto->id}")->assertForbidden();
        $this->assertFalse($this->ana->fresh()->esAdmin());
        $this->get('/')->assertDontSee('href="'.route('usuarios.index').'"', false);

        $this->actingAs($this->admin)->get('/usuarios')->assertOk()->assertSee('Ana')->assertSee('Beto');
    }

    public function test_resumen_del_vendedor_solo_cuenta_lo_visible(): void
    {
        $this->actingAs($this->ana)->get('/dashboard')->assertOk();
        $resumen = app(SeguimientoService::class)->resumenEmbudo(Prospecto::visiblesPara($this->ana));
        $this->assertSame(2, array_sum($resumen['por_servicio']));
    }
}
