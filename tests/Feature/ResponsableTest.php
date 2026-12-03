<?php

namespace Tests\Feature;

use App\Mail\AvisoAsignacion;
use App\Models\HistorialEstado;
use App\Models\Prospecto;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * El responsable se asigna o cambia desde "Editar" (solo admin y solo con la oportunidad abierta).
 */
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

    /** Guarda el formulario Editar con los mismos datos y el responsable indicado. */
    private function asignar(Prospecto $p, int|string|null $responsableId, array $cambios = [])
    {
        $p->refresh();

        return $this->from("/prospectos/{$p->id}/editar")->put("/prospectos/{$p->id}", $cambios + [
            'nombre' => $p->nombre, 'empresa' => $p->empresa, 'telefono' => $p->telefono, 'email' => $p->email,
            'servicio' => $p->servicio->value, 'origen' => $p->origen->value, 'valor_estimado' => (float) $p->valor_estimado,
            'notas' => $p->notas, 'responsable_id' => $responsableId,
        ]);
    }

    private function cambiosDeResponsable(): int
    {
        return HistorialEstado::whereColumn('estado_anterior', 'estado_nuevo')->count();
    }

    public function test_la_ficha_ya_no_tiene_el_selector_y_editar_si(): void
    {
        $p = $this->prospecto('projas@rojasasoc.pe');   // consultora: sin asignar
        $this->actingAs($this->admin);

        $this->get("/prospectos/{$p->id}")->assertOk()
            ->assertDontSee('name="responsable_id"', false)->assertDontSee('>Cambiar<', false)->assertSee('Sin asignar');
        $this->get("/prospectos/{$p->id}/editar")->assertOk()
            ->assertSee('id="responsable_id"', false)->assertSee('se le avisa por correo al nuevo responsable');
    }

    public function test_el_admin_asigna_desde_editar_y_queda_en_el_historial(): void
    {
        $p = $this->prospecto('projas@rojasasoc.pe');

        $this->actingAs($this->admin)->asignar($p, $this->lucia->id)
            ->assertRedirect("/prospectos/{$p->id}")->assertSessionHas('ok');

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

        $this->actingAs($this->admin)->asignar($p, $this->martin->id)->assertRedirect("/prospectos/{$p->id}");

        $p->refresh();
        $this->assertSame($this->martin->id, $p->responsable_id);
        $this->assertEquals($antes, $p->only(['estado', 'proximo_seguimiento']));
        $this->actingAs($this->lucia)->get("/prospectos/{$p->id}")->assertForbidden();
        $this->actingAs($this->martin)->get("/prospectos/{$p->id}")->assertOk();
    }

    public function test_guardar_sin_cambiar_el_responsable_no_ensucia_el_historial(): void
    {
        $p = $this->prospecto('carla@booklovers.pe');
        $this->actingAs($this->admin);

        $this->asignar($p, $this->lucia->id, ['notas' => 'Nota corregida']);
        $this->assertSame(0, $this->cambiosDeResponsable());
        Mail::assertNothingSent();

        $this->asignar($p, '');
        $this->assertNull($p->fresh()->responsable_id);
        $this->assertSame(1, $this->cambiosDeResponsable());
    }

    public function test_el_vendedor_no_puede_cambiar_el_responsable(): void
    {
        $p = $this->prospecto('carla@booklovers.pe');    // de Lucía

        $this->actingAs($this->lucia)->get("/prospectos/{$p->id}/editar")->assertOk()->assertDontSee('id="responsable_id"', false);
        $this->asignar($p, $this->martin->id)->assertRedirect("/prospectos/{$p->id}");
        $this->assertSame($this->lucia->id, $p->fresh()->responsable_id);
        $this->assertSame(0, $this->cambiosDeResponsable());
    }

    public function test_responsable_inexistente_se_rechaza(): void
    {
        $p = $this->prospecto('carla@booklovers.pe');

        $this->actingAs($this->admin)->asignar($p, 9999)
            ->assertRedirect("/prospectos/{$p->id}/editar")->assertSessionHasErrors('responsable_id');
        $this->assertSame($this->lucia->id, $p->fresh()->responsable_id);
    }

    public function test_no_se_cambia_el_responsable_de_una_venta_ganada_o_perdida(): void
    {
        $ganado = $this->prospecto('atorres@grupoiec.pe');     // de Lucía
        $perdido = $this->prospecto('dvega@vegarepuestos.pe'); // de Martín
        $this->actingAs($this->admin);

        $this->get("/prospectos/{$ganado->id}/editar")->assertOk()
            ->assertDontSee('id="responsable_id"', false)->assertSee('la venta ya finalizó');

        // se pueden corregir otros datos, pero el responsable se ignora
        $this->asignar($ganado, $this->martin->id, ['nombre' => 'Ana Torres V.'])->assertRedirect("/prospectos/{$ganado->id}");
        $this->asignar($perdido, $this->lucia->id)->assertRedirect("/prospectos/{$perdido->id}");

        $this->assertSame(['Ana Torres V.', $this->lucia->id], [$ganado->fresh()->nombre, $ganado->fresh()->responsable_id]);
        $this->assertSame($this->martin->id, $perdido->fresh()->responsable_id);
        $this->assertSame(0, $this->cambiosDeResponsable());
        Mail::assertNothingSent();
    }

    public function test_al_reabrir_ya_se_puede_cambiar(): void
    {
        $perdido = $this->prospecto('dvega@vegarepuestos.pe');
        $this->actingAs($this->admin)->patch("/prospectos/{$perdido->id}/reabrir", ['estado' => 'contactado', '_form' => 'reabrir']);

        $this->asignar($perdido, $this->lucia->id);
        $this->assertSame($this->lucia->id, $perdido->fresh()->responsable_id);
        Mail::assertSent(AvisoAsignacion::class, fn ($m) => $m->hasTo($this->lucia->email) && $m->anterior === 'Martín Flores');
    }

    public function test_aviso_por_correo_al_nuevo_responsable(): void
    {
        $p = $this->prospecto('msalazar@beltec.pe');   // de Lucía, en negociación
        $this->actingAs($this->admin)->asignar($p, $this->martin->id);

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

        $this->asignar($p, '');
        $this->asignar($p, $this->admin->id);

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

        $this->actingAs($this->admin)->asignar($p, $this->martin->id)->assertRedirect("/prospectos/{$p->id}");
        $this->assertSame($this->martin->id, $p->fresh()->responsable_id);
    }
}
