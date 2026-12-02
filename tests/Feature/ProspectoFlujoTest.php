<?php

namespace Tests\Feature;

use App\Models\Prospecto;
use App\Models\User;
use App\Services\SeguimientoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Flujos web del seguimiento comercial. */
class ProspectoFlujoTest extends TestCase
{
    use RefreshDatabase;

    private User $vendedor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->vendedor = User::factory()->create(['name' => 'Ana']);
    }

    private function d(int $n): string
    {
        return today()->addDays($n)->toDateString();
    }

    private function crear(array $extra = []): Prospecto
    {
        return app(SeguimientoService::class)->crearProspecto([
            'nombre' => 'Carla Mendoza', 'empresa' => 'Librería Book Lovers', 'servicio' => 'tienda_virtual',
            'telefono' => '987 654 321', 'email' => 'carla@booklovers.pe', 'responsable_id' => $this->vendedor->id,
        ] + $extra, $this->vendedor);
    }

    public function test_registrar_prospecto(): void
    {
        $resp = $this->actingAs($this->vendedor)->post('/prospectos', [
            'nombre' => 'Jorge Quispe', 'empresa' => 'Uniformes Andinos SAC', 'telefono' => '+51 999 111 222',
            'email' => 'jquispe@uniformesandinos.pe', 'servicio' => 'diseno_web', 'origen' => 'whatsapp',
            'valor_estimado' => '2200', 'notas' => 'Landing corporativa',
        ]);

        $p = Prospecto::firstOrFail();
        $resp->assertRedirect("/prospectos/{$p->id}")->assertSessionHas('ok');
        $this->assertSame('nuevo', $p->estado->value);
        $this->assertSame($this->d(1), $p->proximo_seguimiento->toDateString());   // mañana por defecto
        $this->assertSame($this->vendedor->id, $p->responsable_id);                // el vendedor queda como responsable
        $this->assertSame('Prospecto registrado', $p->historial()->first()->nota);
        $this->get("/prospectos/{$p->id}")->assertOk()->assertSee('Jorge Quispe')->assertSee('Próximo seguimiento en 1 día(s)');
    }

    public function test_validacion_conserva_los_datos_escritos(): void
    {
        $this->actingAs($this->vendedor)->from('/prospectos/nuevo')->post('/prospectos', [
            'nombre' => 'Sin contacto', 'empresa' => 'Mi empresa', 'servicio' => 'seo', 'valor_estimado' => '-1',
        ])
            ->assertRedirect('/prospectos/nuevo')
            ->assertSessionHasErrors(['telefono' => 'Debe indicar al menos un teléfono o un correo.'])
            ->assertSessionHasErrors(['valor_estimado' => 'El valor estimado no puede ser negativo.'])
            ->assertSessionHasInput('empresa', 'Mi empresa');
        $this->assertSame(0, Prospecto::count());
    }

    public function test_duplicado_rechazado_indica_que_prospecto_existe(): void
    {
        $existente = $this->crear();

        $this->actingAs($this->vendedor)->from('/prospectos/nuevo')->post('/prospectos', [
            'nombre' => 'Otra persona', 'servicio' => 'seo', 'telefono' => '987654321',
        ])
            ->assertRedirect('/prospectos/nuevo')
            ->assertSessionHasErrors(['telefono' => "Ya existe un prospecto con ese teléfono (#{$existente->id} Carla Mendoza)"])
            ->assertSessionHasInput('nombre', 'Otra persona');

        $this->from('/prospectos/nuevo')->post('/prospectos', [
            'nombre' => 'Otra persona', 'servicio' => 'seo', 'email' => 'CARLA@booklovers.pe',
        ])->assertSessionHasErrors(['email' => "Ya existe un prospecto con ese correo (#{$existente->id} Carla Mendoza)"]);

        $this->assertSame(1, Prospecto::count());
    }

    public function test_registrar_contacto(): void
    {
        $p = $this->crear();

        $this->actingAs($this->vendedor)->post("/prospectos/{$p->id}/contactos", [
            '_form' => 'contacto', 'fecha' => $this->d(0), 'medio' => 'whatsapp', 'resumen' => 'Envió lista de productos',
        ])->assertRedirect("/prospectos/{$p->id}")->assertSessionHas('ok');

        $p->refresh();
        $this->assertSame('contactado', $p->estado->value);
        $this->assertSame($this->d(3), $p->proximo_seguimiento->toDateString());
        $c = $p->contactos()->firstOrFail();
        $this->assertSame($this->vendedor->id, $c->user_id);
        $this->get("/prospectos/{$p->id}")->assertSee('Envió lista de productos');
    }

    public function test_registrar_contacto_con_errores_vuelve_con_mensaje(): void
    {
        $p = $this->crear();

        // seguimiento no posterior al contacto (regla del servicio)
        $this->actingAs($this->vendedor)->from("/prospectos/{$p->id}")->post("/prospectos/{$p->id}/contactos", [
            '_form' => 'contacto', 'medio' => 'llamada', 'resumen' => 'x', 'proximo_seguimiento' => $this->d(0),
        ])->assertRedirect("/prospectos/{$p->id}")
            ->assertSessionHasErrorsIn('contacto', ['proximo_seguimiento' => 'El próximo seguimiento debe ser posterior a la fecha del contacto']);

        // contacto futuro y sin resumen (Form Request)
        $this->post("/prospectos/{$p->id}/contactos", [
            '_form' => 'contacto', 'medio' => 'llamada', 'resumen' => '', 'fecha' => $this->d(2),
        ])->assertSessionHasErrorsIn('contacto', ['resumen', 'fecha']);

        // Perdido no se marca desde el contacto
        $this->post("/prospectos/{$p->id}/contactos", [
            '_form' => 'contacto', 'medio' => 'llamada', 'resumen' => 'x', 'nuevo_estado' => 'perdido',
        ])->assertSessionHasErrorsIn('contacto', ['nuevo_estado']);

        $this->assertSame(0, $p->contactos()->count());
    }

    public function test_contacto_ganado_cierra_la_oportunidad(): void
    {
        $p = $this->crear();
        $this->actingAs($this->vendedor)->post("/prospectos/{$p->id}/contactos", [
            '_form' => 'contacto', 'medio' => 'reunion', 'resumen' => 'Aprobó la propuesta', 'nuevo_estado' => 'ganado',
        ])->assertSessionHas('ok');

        $p->refresh();
        $this->assertSame('ganado', $p->estado->value);
        $this->assertNull($p->proximo_seguimiento);
        $this->get("/prospectos/{$p->id}")->assertSee('Reabrir oportunidad')->assertDontSee('Registrar contacto realizado');
    }

    public function test_ver_ficha(): void
    {
        $p = $this->crear(['proximo_seguimiento' => $this->d(0)]);

        $this->actingAs($this->vendedor)->get("/prospectos/{$p->id}")
            ->assertOk()
            ->assertSee('Carla Mendoza')
            ->assertSee('Librería Book Lovers')
            ->assertSee('Seguimiento HOY')
            ->assertSee('Historial de contactos')
            ->assertSee('Historial de estados')
            ->assertSee('Prospecto registrado');
    }

    public function test_reprogramar(): void
    {
        $p = $this->crear();

        $this->actingAs($this->vendedor)->patch("/prospectos/{$p->id}/reprogramar", [
            '_form' => 'reprogramar', 'proximo_seguimiento' => $this->d(10),
        ])->assertRedirect("/prospectos/{$p->id}")->assertSessionHas('ok');
        $this->assertSame($this->d(10), $p->fresh()->proximo_seguimiento->toDateString());

        $this->from("/prospectos/{$p->id}")->patch("/prospectos/{$p->id}/reprogramar", [
            '_form' => 'reprogramar', 'proximo_seguimiento' => $this->d(-1),
        ])->assertSessionHasErrorsIn('reprogramar', ['proximo_seguimiento' => 'La fecha de seguimiento no puede ser anterior a hoy.']);
        $this->assertSame($this->d(10), $p->fresh()->proximo_seguimiento->toDateString());
    }

    public function test_marcar_perdido(): void
    {
        $p = $this->crear();

        $this->actingAs($this->vendedor)->from("/prospectos/{$p->id}")->patch("/prospectos/{$p->id}/perdido", ['_form' => 'perdido', 'motivo' => ''])
            ->assertSessionHasErrorsIn('perdido', ['motivo' => 'Indique el motivo de la pérdida.']);
        $this->assertSame('nuevo', $p->fresh()->estado->value);

        $this->patch("/prospectos/{$p->id}/perdido", ['_form' => 'perdido', 'motivo' => 'Presupuesto muy bajo'])
            ->assertRedirect("/prospectos/{$p->id}")->assertSessionHas('ok');
        $p->refresh();
        $this->assertSame('perdido', $p->estado->value);
        $this->assertSame('Presupuesto muy bajo', $p->motivo_perdida);
        $this->assertNull($p->proximo_seguimiento);

        // ya no admite contactos ni reprogramación
        $this->from("/prospectos/{$p->id}")->post("/prospectos/{$p->id}/contactos", ['_form' => 'contacto', 'medio' => 'llamada', 'resumen' => 'x'])
            ->assertSessionHas('error');
        $this->from("/prospectos/{$p->id}")->patch("/prospectos/{$p->id}/reprogramar", ['_form' => 'reprogramar', 'proximo_seguimiento' => $this->d(2)])
            ->assertSessionHasErrorsIn('reprogramar', ['general' => 'No se puede reprogramar una oportunidad cerrada']);
    }

    public function test_reabrir(): void
    {
        $p = $this->crear();
        app(SeguimientoService::class)->marcarPerdido($p, 'Sin respuesta', $this->vendedor);

        $this->actingAs($this->vendedor)->patch("/prospectos/{$p->id}/reabrir", ['_form' => 'reabrir', 'estado' => 'cotizacion_enviada'])
            ->assertRedirect("/prospectos/{$p->id}")->assertSessionHas('ok');

        $p->refresh();
        $this->assertSame('cotizacion_enviada', $p->estado->value);
        $this->assertSame($this->d(2), $p->proximo_seguimiento->toDateString());
        $this->assertNull($p->motivo_perdida);
        $this->assertSame(['nuevo', 'perdido', 'cotizacion_enviada'],
            $p->historial()->orderBy('id')->get()->map(fn ($h) => $h->estado_nuevo->value)->all());

        // reabrir una abierta o a un estado cerrado no se permite
        $this->from("/prospectos/{$p->id}")->patch("/prospectos/{$p->id}/reabrir", ['_form' => 'reabrir', 'estado' => 'contactado'])
            ->assertSessionHasErrorsIn('reabrir', ['general']);
        $this->patch("/prospectos/{$p->id}/reabrir", ['_form' => 'reabrir', 'estado' => 'ganado'])
            ->assertSessionHasErrorsIn('reabrir', ['estado']);
    }

    public function test_editar_datos_del_prospecto(): void
    {
        $p = $this->crear();

        $this->actingAs($this->vendedor)->put("/prospectos/{$p->id}", [
            'nombre' => 'Carla M.', 'empresa' => 'Book Lovers', 'servicio' => 'catalogo_whatsapp',
            'telefono' => '987654321', 'email' => 'carla@booklovers.pe', 'origen' => 'referido', 'valor_estimado' => '5000',
        ])->assertRedirect("/prospectos/{$p->id}");

        $p->refresh();
        $this->assertSame('Carla M.', $p->nombre);
        $this->assertSame('catalogo_whatsapp', $p->servicio->value);
        $this->assertEquals(5000, $p->valor_estimado);
        $this->assertSame($this->vendedor->id, $p->responsable_id);
    }

    public function test_exportar_csv(): void
    {
        $this->crear();
        app(SeguimientoService::class)->crearProspecto(['nombre' => 'Marco', 'empresa' => 'Beltec Energía',
            'servicio' => 'aplicacion_web', 'email' => 'm@beltec.pe', 'valor_estimado' => 15000]);

        $resp = $this->actingAs($this->vendedor)->get('/prospectos/exportar');
        $resp->assertOk();
        $this->assertStringContainsString('text/csv', $resp->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment; filename=prospectos-', $resp->headers->get('Content-Disposition'));
        $csv = $resp->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('Nombre,Empresa,Teléfono,Correo,Servicio', $csv);
        $this->assertStringContainsString('Librería Book Lovers', $csv);
        $this->assertStringContainsString('"Aplicación web a medida"', $csv);
        $this->assertStringContainsString('15000.00', $csv);

        // respeta los filtros
        $filtrado = $this->get('/prospectos/exportar?servicio=tienda_virtual')->streamedContent();
        $this->assertStringContainsString('Carla Mendoza', $filtrado);
        $this->assertStringNotContainsString('Beltec', $filtrado);
    }
}
