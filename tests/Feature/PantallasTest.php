<?php

namespace Tests\Feature;

use App\Models\Prospecto;
use App\Models\User;
use App\Services\SeguimientoService;
use Database\Seeders\DatosDemo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Todas las pantallas se muestran sin errores con los datos de ejemplo. */
class PantallasTest extends TestCase
{
    use RefreshDatabase;

    public function test_todas_las_pantallas_se_muestran_para_el_admin(): void
    {
        $admin = User::factory()->admin()->create();
        $ids = DatosDemo::cargar(app(SeguimientoService::class));
        $this->actingAs($admin);

        $this->get('/')->assertOk()->assertSee('Tienes 4 seguimientos por atender')
            ->assertSee('2 vencidos y 2 para hoy.')->assertSee('Atender ahora')->assertSee('Uniformes Andinos SAC')
            ->assertSee('Vencido hace 2 días')->assertSee('Para hoy')->assertSee('Valor en curso')
            ->assertSee('Dónde está el dinero')->assertSee('Cierres');
        $this->get('/prospectos')->assertOk()->assertSee('Beltec Energía');
        $this->get('/prospectos?servicio=diseno_web&estado=contactado&q=jorge')->assertOk()
            ->assertSee('Jorge Quispe')->assertDontSee('Ana Torres');
        $this->get('/prospectos/nuevo')->assertOk()->assertSee('Registrar prospecto');
        $this->get('/embudo')->assertRedirect('/dashboard');
        $this->get('/dashboard')->assertOk()->assertSee('50%');
        $this->get('/usuarios')->assertOk();
        $this->get('/usuarios/nuevo')->assertOk();
        $this->get("/usuarios/{$admin->id}/editar")->assertOk();

        $this->get("/prospectos/{$ids['libreria']}/editar")->assertOk()->assertSee('Zona de peligro');

        foreach ($ids as $id) {
            $this->get("/prospectos/{$id}")->assertOk();
            $this->get("/prospectos/{$id}/editar")->assertOk();
        }
        $this->get("/prospectos/{$ids['libreria']}")->assertSee('Seguimiento HOY')->assertSee('Registrar contacto realizado');
        $this->get("/prospectos/{$ids['perdido']}")->assertSee('Presupuesto muy bajo')->assertSee('Reabrir oportunidad');
        $this->assertSame(8, Prospecto::count());
    }

    public function test_pantalla_de_login(): void
    {
        $this->get('/login')->assertOk()->assertSee('Entrar');
    }
}
