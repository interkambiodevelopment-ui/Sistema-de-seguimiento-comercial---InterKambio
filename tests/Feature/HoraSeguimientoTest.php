<?php

namespace Tests\Feature;

use App\Exceptions\ReglaNegocioException;
use App\Mail\RecordatoriosDiarios;
use App\Models\Contacto;
use App\Models\Prospecto;
use App\Models\User;
use App\Services\SeguimientoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HoraSeguimientoTest extends TestCase
{
    use RefreshDatabase;

    private SeguimientoService $svc;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-02 10:00:00');
        $this->seed();
        $this->svc = app(SeguimientoService::class);
        $this->admin = User::where('email', 'admin@interkambio.test')->firstOrFail();
    }

    private function p(string $email): Prospecto
    {
        return Prospecto::where('email', $email)->firstOrFail();
    }

    public function test_helpers_de_hora(): void
    {
        $this->assertSame('3:30 p. m.', hora_corta('15:30'));
        $this->assertSame('9:05 a. m.', hora_corta('09:05:00'));
        $this->assertSame('12:00 p. m.', hora_corta('12:00'));
        $this->assertSame('12:15 a. m.', hora_corta('00:15'));
        $this->assertSame('', hora_corta(null));
        $this->assertSame('04/12/2026 · 10:30 a. m.', seguimiento_texto(now()->setDate(2026, 12, 4), '10:30'));
        $this->assertSame('04/12/2026', seguimiento_texto(now()->setDate(2026, 12, 4), null));
    }

    public function test_registrar_contacto_con_fecha_y_hora_desde_la_ficha(): void
    {
        $p = $this->p('projas@rojasasoc.pe');

        $this->actingAs($this->admin)->get("/prospectos/{$p->id}")
            ->assertSee('name="hora_seguimiento"', false)->assertSee('Hora');

        $this->post("/prospectos/{$p->id}/contactos", [
            '_form' => 'contacto', 'medio' => 'whatsapp', 'resumen' => 'Confirmación de servicio',
            'proximo_seguimiento' => '2026-12-04', 'hora_seguimiento' => '15:30',
        ])->assertRedirect("/prospectos/{$p->id}")
            ->assertSessionHas('ok', 'Contacto registrado. Próximo seguimiento: 04/12/2026 · 3:30 p. m.');

        $p->refresh();
        $this->assertSame('2026-12-04', $p->proximo_seguimiento->toDateString());
        $this->assertSame('15:30', substr($p->hora_seguimiento, 0, 5));
        $this->assertSame('15:30', substr(Contacto::where('prospecto_id', $p->id)->latest('id')->value('hora_seguimiento'), 0, 5));

        $this->get("/prospectos/{$p->id}")
            ->assertSee('04/12/2026 · 3:30 p. m.')                       // datos e historial
            ->assertSee('Siguiente seguimiento: 04/12/2026 · 3:30 p. m.');
    }

    public function test_hora_sin_fecha_se_rechaza_y_fecha_automatica_queda_sin_hora(): void
    {
        $p = $this->p('projas@rojasasoc.pe');

        try {
            $this->svc->registrarContacto($p, ['medio' => 'llamada', 'resumen' => 'x', 'hora_seguimiento' => '10:00']);
            $this->fail('Debió rechazar la hora sin fecha');
        } catch (ReglaNegocioException $e) {
            $this->assertSame('hora_seguimiento', $e->campo);
        }

        $this->svc->registrarContacto($p, ['medio' => 'llamada', 'resumen' => 'Sin hora']);
        $this->assertNull($p->fresh()->hora_seguimiento);
    }

    public function test_hora_con_formato_invalido_se_rechaza_en_el_formulario(): void
    {
        $p = $this->p('projas@rojasasoc.pe');

        $this->actingAs($this->admin)->from("/prospectos/{$p->id}")->post("/prospectos/{$p->id}/contactos", [
            '_form' => 'contacto', 'medio' => 'whatsapp', 'resumen' => 'x',
            'proximo_seguimiento' => '2026-12-04', 'hora_seguimiento' => '25:99',
        ])->assertSessionHasErrorsIn('contacto', 'hora_seguimiento');
        $this->assertSame(0, Contacto::where('prospecto_id', $p->id)->count());
    }

    public function test_un_nuevo_contacto_sin_hora_borra_la_hora_anterior(): void
    {
        $p = $this->p('projas@rojasasoc.pe');
        $this->svc->registrarContacto($p, ['medio' => 'llamada', 'resumen' => 'a', 'proximo_seguimiento' => '2026-12-04', 'hora_seguimiento' => '09:00']);
        $this->svc->registrarContacto($p, ['medio' => 'llamada', 'resumen' => 'b', 'proximo_seguimiento' => '2026-12-05']);

        $this->assertSame('2026-12-05', $p->fresh()->proximo_seguimiento->toDateString());
        $this->assertNull($p->fresh()->hora_seguimiento);
    }

    public function test_ganado_cierra_sin_fecha_ni_hora(): void
    {
        $p = $this->p('msalazar@beltec.pe');
        $this->svc->registrarContacto($p, ['medio' => 'reunion', 'resumen' => 'Firmó', 'nuevo_estado' => 'ganado',
            'proximo_seguimiento' => '2026-12-04', 'hora_seguimiento' => '10:00']);

        $p->refresh();
        $this->assertNull($p->proximo_seguimiento);
        $this->assertNull($p->hora_seguimiento);
    }

    public function test_reprogramar_con_hora_y_sin_hora(): void
    {
        $p = $this->p('carla@booklovers.pe');
        $this->actingAs($this->admin);

        $this->patch("/prospectos/{$p->id}/reprogramar", ['_form' => 'reprogramar', 'proximo_seguimiento' => '2026-12-03', 'hora_seguimiento' => '11:00'])
            ->assertSessionHas('ok', 'Seguimiento reprogramado para el 03/12/2026 · 11:00 a. m.');
        $this->assertSame('11:00', substr($p->fresh()->hora_seguimiento, 0, 5));

        // la ficha propone la hora actual al reprogramar
        $this->get("/prospectos/{$p->id}")->assertSee('value="11:00"', false);

        $this->patch("/prospectos/{$p->id}/reprogramar", ['_form' => 'reprogramar', 'proximo_seguimiento' => '2026-12-06', 'hora_seguimiento' => ''])
            ->assertSessionHas('ok', 'Seguimiento reprogramado para el 06/12/2026.');
        $this->assertNull($p->fresh()->hora_seguimiento);
    }

    public function test_marcar_perdido_y_mensaje_entrante_borran_la_hora(): void
    {
        $a = $this->p('carla@booklovers.pe');
        $b = $this->p('lparedes@chevereimports.pe');   // seguimiento en 2 días
        $this->svc->reprogramar($a, '2026-12-04', null, '10:00');
        $this->svc->reprogramar($b, '2026-12-04', null, '10:00');

        $this->svc->marcarPerdido($a, 'Sin presupuesto');
        $this->svc->registrarMensajeEntrante($b, 'Hola, ¿pueden llamarme mañana?');

        $this->assertNull($a->fresh()->hora_seguimiento);
        $this->assertSame('2026-12-03', $b->fresh()->proximo_seguimiento->toDateString());
        $this->assertNull($b->fresh()->hora_seguimiento);
    }

    public function test_nuevo_prospecto_con_hora_del_primer_seguimiento(): void
    {
        $this->actingAs($this->admin)->get('/prospectos/nuevo')->assertSee('id="hora_seguimiento"', false);

        $this->post('/prospectos', ['nombre' => 'Con Hora', 'telefono' => '900123456', 'servicio' => 'seo', 'origen' => 'llamada',
            'valor_estimado' => 100, 'proximo_seguimiento' => '2026-12-03', 'hora_seguimiento' => '16:00']);
        $this->assertSame('16:00', substr(Prospecto::where('nombre', 'Con Hora')->value('hora_seguimiento'), 0, 5));

        $this->from('/prospectos/nuevo')->post('/prospectos', ['nombre' => 'Sin Fecha', 'telefono' => '900654321', 'servicio' => 'seo',
            'origen' => 'llamada', 'valor_estimado' => 100, 'hora_seguimiento' => '16:00'])
            ->assertSessionHasErrors('hora_seguimiento');
        $this->assertFalse(Prospecto::where('nombre', 'Sin Fecha')->exists());
    }

    public function test_hoy_ordena_por_hora_y_la_muestra(): void
    {
        $libreria = $this->p('carla@booklovers.pe');   // para hoy, S/ 4,500
        $correos = $this->p('rdelgado@delgadoing.pe'); // para hoy, S/ 600
        $this->svc->reprogramar($correos, '2026-12-02', null, '09:00');
        $this->svc->reprogramar($libreria, '2026-12-02', null, '16:00');

        $hoy = array_map(fn ($r) => $r->prospecto->id, $this->svc->recordatorios()['hoy']);
        $this->assertSame([$correos->id, $libreria->id], $hoy);   // antes iba primero el de mayor valor

        $this->actingAs($this->admin)->get('/')->assertSeeInOrder(['Para hoy · 9:00 a. m.', 'Para hoy · 4:00 p. m.']);
        $this->get("/prospectos/{$correos->id}")->assertSee('Seguimiento HOY a las 9:00 a. m.');
    }

    public function test_correo_diario_y_csv_incluyen_la_hora(): void
    {
        $p = $this->p('carla@booklovers.pe');
        $this->svc->reprogramar($p, '2026-12-02', null, '16:00');

        $html = (new RecordatoriosDiarios($this->admin, $this->svc->recordatorios(), now()->startOfDay()))->render();
        $this->assertStringContainsString('02/12/2026 · 4:00 p. m.', $html);

        $csv = $this->actingAs($this->admin)->get('/prospectos/exportar')->streamedContent();
        $this->assertStringContainsString('"Próximo seguimiento",Hora,Responsable', $csv);
        $this->assertStringContainsString('2026-12-02,16:00,', $csv);
    }
}
