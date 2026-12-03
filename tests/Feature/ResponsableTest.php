<?php

namespace Tests\Feature;

use App\Models\HistorialEstado;
use App\Models\Prospecto;
use App\Models\User;
use App\Services\DashboardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ResponsableTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $lucia;

    private User $martin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-02 10:00:00');
        $this->seed();
        $this->admin = User::where('email', 'admin@interkambio.test')->firstOrFail();
        $this->lucia = User::where('email', 'lucia@interkambio.test')->firstOrFail();
        $this->martin = User::where('email', 'martin@interkambio.test')->firstOrFail();
    }

    private function prospecto(string $email): Prospecto
    {
        return Prospecto::where('email', $email)->firstOrFail();
    }

    public function test_el_admin_asigna_un_prospecto_sin_responsable_desde_la_ficha(): void
    {
        $p = $this->prospecto('projas@rojasasoc.pe');   // consultora: sin asignar

        $this->actingAs($this->admin)->get("/prospectos/{$p->id}")->assertOk()
            ->assertSee('name="responsable_id"', false)->assertSee('Cambiar');

        $this->patch("/prospectos/{$p->id}/responsable", ['responsable_id' => $this->lucia->id])
            ->assertRedirect("/prospectos/{$p->id}")
            ->assertSessionHas('ok', 'Ahora el responsable es Lucía Ramos.');

        $this->assertSame($this->lucia->id, $p->fresh()->responsable_id);
        $h = HistorialEstado::where('prospecto_id', $p->id)->latest('id')->first();
        $this->assertTrue($h->esCambioDeResponsable());
        $this->assertSame('Responsable: Sin asignar → Lucía Ramos', $h->nota);
        $this->assertSame($this->admin->id, $h->user_id);

        $this->get("/prospectos/{$p->id}")->assertSee('Cambio de responsable')->assertSee('Sin asignar → Lucía Ramos');
    }

    public function test_se_puede_cambiar_en_plena_negociacion_sin_tocar_estado_ni_seguimiento(): void
    {
        $p = $this->prospecto('msalazar@beltec.pe');     // energía: Negociación, de Lucía
        $antes = $p->only(['estado', 'proximo_seguimiento']);

        $this->actingAs($this->admin)->patch("/prospectos/{$p->id}/responsable", ['responsable_id' => $this->martin->id])
            ->assertSessionHas('ok', 'Ahora el responsable es Martín Flores.');

        $p->refresh();
        $this->assertSame($this->martin->id, $p->responsable_id);
        $this->assertEquals($antes, $p->only(['estado', 'proximo_seguimiento']));
        // Lucía ya no lo ve; Martín sí
        $this->actingAs($this->lucia)->get("/prospectos/{$p->id}")->assertForbidden();
        $this->actingAs($this->martin)->get("/prospectos/{$p->id}")->assertOk();
    }

    public function test_quitar_el_responsable_y_repetir_el_mismo_no_ensucia_el_historial(): void
    {
        $p = $this->prospecto('carla@booklovers.pe');
        $this->actingAs($this->admin);

        $this->patch("/prospectos/{$p->id}/responsable", ['responsable_id' => $this->lucia->id])
            ->assertSessionHas('ok', 'El responsable no cambió.');
        $this->assertSame(0, HistorialEstado::where('prospecto_id', $p->id)->whereColumn('estado_anterior', 'estado_nuevo')->count());

        $this->patch("/prospectos/{$p->id}/responsable", ['responsable_id' => ''])
            ->assertSessionHas('ok', 'El prospecto quedó sin responsable.');
        $this->assertNull($p->fresh()->responsable_id);
    }

    public function test_el_vendedor_no_puede_cambiar_el_responsable(): void
    {
        $p = $this->prospecto('carla@booklovers.pe');    // de Lucía

        $this->actingAs($this->lucia)->get("/prospectos/{$p->id}")->assertOk()->assertDontSee('name="responsable_id"', false);
        $this->patch("/prospectos/{$p->id}/responsable", ['responsable_id' => $this->martin->id])
            ->assertForbidden();
        $this->assertSame($this->lucia->id, $p->fresh()->responsable_id);
    }

    public function test_responsable_inexistente_se_rechaza(): void
    {
        $p = $this->prospecto('carla@booklovers.pe');

        $this->actingAs($this->admin)->from("/prospectos/{$p->id}")
            ->patch("/prospectos/{$p->id}/responsable", ['responsable_id' => 9999])
            ->assertRedirect("/prospectos/{$p->id}")
            ->assertSessionHasErrorsIn('responsable', 'responsable_id');
        $this->assertSame($this->lucia->id, $p->fresh()->responsable_id);
    }

    public function test_cambiar_responsable_desde_editar_tambien_queda_en_el_historial(): void
    {
        $p = $this->prospecto('projas@rojasasoc.pe');

        $this->actingAs($this->admin)->put("/prospectos/{$p->id}", [
            'nombre' => $p->nombre, 'empresa' => $p->empresa, 'telefono' => $p->telefono, 'email' => $p->email,
            'servicio' => $p->servicio->value, 'origen' => $p->origen->value, 'valor_estimado' => 1800,
            'responsable_id' => $this->martin->id,
        ])->assertRedirect("/prospectos/{$p->id}");

        $this->assertSame('Responsable: Sin asignar → Martín Flores',
            HistorialEstado::where('prospecto_id', $p->id)->latest('id')->value('nota'));
    }

    public function test_un_cambio_de_responsable_en_un_ganado_o_perdido_no_altera_ficha_ni_dashboard(): void
    {
        $ganado = $this->prospecto('atorres@grupoiec.pe');
        $perdido = $this->prospecto('dvega@vegarepuestos.pe');
        $this->travelTo('2026-12-02 12:00:00');
        $this->actingAs($this->admin)->patch("/prospectos/{$ganado->id}/responsable", ['responsable_id' => $this->martin->id]);
        $this->patch("/prospectos/{$perdido->id}/responsable", ['responsable_id' => $this->lucia->id]);

        // el tiempo de cierre sigue contando desde el día en que se ganó (hace 20 días), no desde hoy
        $this->assertSame(10.0, app(DashboardService::class)->generar([], $this->admin)['tiempos']['cierre']);
        // la ficha del perdido sigue mostrando hasta dónde llegó (Cotización enviada)
        $html = $this->get("/prospectos/{$perdido->id}")->assertOk()->assertSee('Cambio de responsable')->getContent();
        $this->assertSame(3, substr_count($html, 'ik-paso hecho'));   // Nuevo, Contactado, Cotización enviada
    }
}
