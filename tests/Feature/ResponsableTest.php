<?php

namespace Tests\Feature;

use App\Mail\AvisoAsignacion;
use App\Models\HistorialEstado;
use App\Models\Prospecto;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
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
        Mail::fake();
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

    public function test_no_se_cambia_el_responsable_de_una_venta_ganada_o_perdida(): void
    {
        $ganado = $this->prospecto('atorres@grupoiec.pe');     // de Lucía
        $perdido = $this->prospecto('dvega@vegarepuestos.pe'); // de Martín
        $this->actingAs($this->admin);

        // la ficha no muestra el selector
        $this->get("/prospectos/{$ganado->id}")->assertOk()
            ->assertDontSee('name="responsable_id"', false)->assertSee('Venta finalizada');

        foreach ([[$ganado, $this->martin], [$perdido, $this->lucia]] as [$p, $otro]) {
            $antes = $p->responsable_id;
            $this->from("/prospectos/{$p->id}")->patch("/prospectos/{$p->id}/responsable", ['responsable_id' => $otro->id, '_form' => 'responsable'])
                ->assertRedirect("/prospectos/{$p->id}")
                ->assertSessionHasErrorsIn('responsable', 'responsable_id');
            $this->assertSame($antes, $p->fresh()->responsable_id);
        }
        $this->assertSame(0, HistorialEstado::whereColumn('estado_anterior', 'estado_nuevo')->count());
        Mail::assertNothingSent();

        // desde Editar: se pueden corregir otros datos, pero el responsable se ignora
        $this->get("/prospectos/{$ganado->id}/editar")->assertOk()
            ->assertDontSee('id="responsable_id"', false)->assertSee('la venta ya finalizó');
        $this->put("/prospectos/{$ganado->id}", [
            'nombre' => 'Ana Torres V.', 'empresa' => $ganado->empresa, 'telefono' => $ganado->telefono, 'email' => $ganado->email,
            'servicio' => $ganado->servicio->value, 'origen' => $ganado->origen->value, 'valor_estimado' => 3000,
            'responsable_id' => $this->martin->id,
        ])->assertRedirect("/prospectos/{$ganado->id}");
        $this->assertSame(['Ana Torres V.', $this->lucia->id], [$ganado->fresh()->nombre, $ganado->fresh()->responsable_id]);
    }

    public function test_al_reabrir_ya_se_puede_cambiar(): void
    {
        $perdido = $this->prospecto('dvega@vegarepuestos.pe');
        $this->actingAs($this->admin)->patch("/prospectos/{$perdido->id}/reabrir", ['estado' => 'contactado', '_form' => 'reabrir']);

        $this->patch("/prospectos/{$perdido->id}/responsable", ['responsable_id' => $this->lucia->id])
            ->assertSessionHas('ok', 'Ahora el responsable es Lucía Ramos.');
        Mail::assertSent(AvisoAsignacion::class, fn ($m) => $m->hasTo($this->lucia->email) && $m->anterior === 'Martín Flores');
    }

    public function test_aviso_por_correo_al_nuevo_responsable(): void
    {
        $p = $this->prospecto('msalazar@beltec.pe');   // de Lucía, en negociación
        $this->actingAs($this->admin)->patch("/prospectos/{$p->id}/responsable", ['responsable_id' => $this->martin->id]);

        Mail::assertSent(AvisoAsignacion::class, 1);
        Mail::assertSent(AvisoAsignacion::class, function (AvisoAsignacion $m) use ($p) {
            $html = $m->render();

            return $m->hasTo($this->martin->email) && ! $m->hasTo($this->lucia->email)
                && $m->hasSubject('Se te asignó el prospecto Marco Salazar')
                && str_contains($html, 'Antes estaba a cargo de Lucía Ramos')
                && str_contains($html, 'Administrador te asignó')
                && str_contains($html, route('prospectos.show', $p));
        });
    }

    public function test_sin_correo_al_quitar_el_responsable_o_si_el_admin_se_asigna_a_si_mismo(): void
    {
        $p = $this->prospecto('carla@booklovers.pe');
        $this->actingAs($this->admin);

        $this->patch("/prospectos/{$p->id}/responsable", ['responsable_id' => '']);
        $this->patch("/prospectos/{$p->id}/responsable", ['responsable_id' => $this->admin->id]);

        $this->assertSame($this->admin->id, $p->fresh()->responsable_id);
        Mail::assertNothingSent();
    }

    public function test_al_registrar_un_prospecto_se_avisa_solo_si_lo_asigna_otro(): void
    {
        $campos = ['servicio' => 'seo', 'origen' => 'llamada', 'valor_estimado' => 500];

        $this->actingAs($this->admin)->post('/prospectos', $campos + ['nombre' => 'Nuevo Uno', 'telefono' => '900111222', 'responsable_id' => $this->martin->id]);
        Mail::assertSent(AvisoAsignacion::class, fn ($m) => $m->hasTo($this->martin->email) && $m->anterior === null);

        $this->actingAs($this->lucia)->post('/prospectos', $campos + ['nombre' => 'Nuevo Dos', 'telefono' => '900333444']);
        Mail::assertSent(AvisoAsignacion::class, 1);   // la vendedora queda a cargo de lo suyo: sin aviso
    }

    public function test_si_falla_el_correo_el_cambio_igual_se_guarda(): void
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP caído'));
        $p = $this->prospecto('msalazar@beltec.pe');

        $this->actingAs($this->admin)->patch("/prospectos/{$p->id}/responsable", ['responsable_id' => $this->martin->id])
            ->assertSessionHas('ok', 'Ahora el responsable es Martín Flores.');
        $this->assertSame($this->martin->id, $p->fresh()->responsable_id);
    }
}
