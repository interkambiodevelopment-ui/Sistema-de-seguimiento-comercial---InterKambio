<?php

namespace Tests\Feature;

use App\Mail\AvisoFormularioWeb;
use App\Models\Prospecto;
use App\Models\User;
use App\Services\FormularioWebService;
use App\Services\SeguimientoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Integración con el formulario de contacto de interkambio.pe (POST /api/formulario). */
class FormularioWebTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'token-de-prueba-123456';

    private User $admin;

    private User $ana;

    private User $beto;

    protected function setUp(): void
    {
        parent::setUp();
        config(['seguimiento.formulario_web.token' => self::TOKEN]);
        Mail::fake();
        $this->admin = User::factory()->admin()->create(['email' => 'admin@interkambio.test']);
        $this->ana = User::factory()->create(['name' => 'Ana', 'email' => 'ana@interkambio.test']);
        $this->beto = User::factory()->create(['name' => 'Beto', 'email' => 'beto@interkambio.test']);
    }

    private function enviar(array $datos, ?string $token = self::TOKEN)
    {
        return $this->withHeaders($token ? ['Authorization' => "Bearer {$token}"] : [])->post('/api/formulario', $datos);
    }

    /** Campos tal como los envía Contact Form 7 con su formulario por defecto. */
    private function cf7(array $extra = []): array
    {
        return $extra + [
            'your-name' => 'Carla Mendoza',
            'your-email' => 'carla@booklovers.pe',
            'your-subject' => 'Cotización tienda online',
            'your-message' => 'Quiero vender libros en inglés con pasarela de pago.',
        ];
    }

    public function test_sin_token_o_con_token_incorrecto_se_rechaza(): void
    {
        $this->enviar($this->cf7(), null)->assertStatus(401)->assertJson(['ok' => false]);
        $this->enviar($this->cf7(), 'otro-token')->assertStatus(401);
        $this->assertSame(0, Prospecto::count());
    }

    public function test_sin_token_configurado_la_integracion_esta_desactivada(): void
    {
        config(['seguimiento.formulario_web.token' => null]);
        $this->enviar($this->cf7())->assertStatus(503);
        $this->assertSame(0, Prospecto::count());
    }

    public function test_crea_prospecto_con_los_campos_de_contact_form_7(): void
    {
        $this->enviar($this->cf7())
            ->assertCreated()
            ->assertJson(['ok' => true, 'accion' => 'creado']);

        $p = Prospecto::firstOrFail();
        $this->assertSame('Carla Mendoza', $p->nombre);
        $this->assertSame('carla@booklovers.pe', $p->email);
        $this->assertSame('formulario_web', $p->origen->value);
        $this->assertSame('nuevo', $p->estado->value);
        $this->assertSame('diseno_web', $p->servicio->value);                 // servicio por defecto
        $this->assertStringContainsString('Asunto: Cotización tienda online', $p->notas);
        $this->assertStringContainsString('Mensaje: Quiero vender libros', $p->notas);
        $this->assertStringContainsString('Servicio por confirmar', $p->notas);
        $this->assertSame(today()->addDay()->toDateString(), $p->proximo_seguimiento->toDateString());
        $this->assertSame($this->ana->id, $p->responsable_id);                // primer turno
    }

    public function test_acepta_json_y_reconoce_el_servicio_por_su_etiqueta(): void
    {
        $this->withHeaders(['X-Token' => self::TOKEN])->postJson('/api/formulario', [
            'nombre' => 'Luis', 'email' => 'luis@chevere.pe', 'telefono' => '944 222 777', 'empresa' => 'Chevere Imports',
            'servicio' => 'catalogo con whatsapp', 'mensaje' => 'Necesito un catálogo',
        ])->assertCreated();

        $p = Prospecto::firstOrFail();
        $this->assertSame('catalogo_whatsapp', $p->servicio->value);
        $this->assertSame('Chevere Imports', $p->empresa);
        $this->assertStringNotContainsString('Servicio por confirmar', (string) $p->notas);
    }

    public function test_servicio_desconocido_usa_el_por_defecto_y_lo_anota(): void
    {
        $this->enviar($this->cf7(['servicio' => 'Hosting']))->assertCreated();
        $p = Prospecto::firstOrFail();
        $this->assertSame('diseno_web', $p->servicio->value);
        $this->assertStringContainsString('Servicio por confirmar (indicado en la web: Hosting)', $p->notas);
    }

    public function test_datos_invalidos_responden_422_en_json(): void
    {
        $this->enviar(['your-name' => '', 'your-email' => 'no-es-correo'])
            ->assertStatus(422)
            ->assertJson(['ok' => false])
            ->assertJsonValidationErrors(['nombre', 'email']);
        $this->enviar(['your-name' => 'X'])->assertStatus(422)->assertJsonValidationErrors(['email']);
        $this->assertSame(0, Prospecto::count());
    }

    public function test_reparte_por_turnos_solo_entre_vendedores(): void
    {
        foreach (['a', 'b', 'c'] as $i => $letra) {
            $this->enviar($this->cf7(['your-email' => "{$letra}@cliente.pe", 'your-name' => "Cliente {$letra}"]))->assertCreated();
        }
        $this->assertSame(
            [$this->ana->id, $this->beto->id, $this->ana->id],
            Prospecto::orderBy('id')->pluck('responsable_id')->all()
        );
        $this->assertSame(0, Prospecto::where('responsable_id', $this->admin->id)->count());
    }

    public function test_sin_vendedores_queda_sin_asignar(): void
    {
        User::where('rol', 'vendedor')->delete();
        $this->enviar($this->cf7())->assertCreated();
        $this->assertNull(Prospecto::firstOrFail()->responsable_id);
    }

    public function test_avisa_por_correo_al_responsable_y_a_los_admin(): void
    {
        $this->enviar($this->cf7())->assertCreated();

        Mail::assertSent(AvisoFormularioWeb::class, 2);
        Mail::assertSent(AvisoFormularioWeb::class, fn ($m) => $m->hasTo('ana@interkambio.test') && $m->accion === 'creado');
        Mail::assertSent(AvisoFormularioWeb::class, fn ($m) => $m->hasTo('admin@interkambio.test'));
        Mail::assertNotSent(AvisoFormularioWeb::class, fn ($m) => $m->hasTo('beto@interkambio.test'));
    }

    public function test_persona_existente_registra_mensaje_entrante_sin_cambiar_el_estado(): void
    {
        $svc = app(SeguimientoService::class);
        $p = $svc->crearProspecto(['nombre' => 'Carla Mendoza', 'servicio' => 'tienda_virtual', 'email' => 'carla@booklovers.pe',
            'responsable_id' => $this->beto->id, 'proximo_seguimiento' => today()->addDays(10)->toDateString()]);

        $this->enviar($this->cf7(['your-email' => 'CARLA@BookLovers.pe', 'your-message' => '¿Tienen novedades?']))
            ->assertOk()
            ->assertJson(['ok' => true, 'accion' => 'mensaje_registrado', 'prospecto_id' => $p->id]);

        $p->refresh();
        $this->assertSame(1, Prospecto::count());
        $this->assertSame('nuevo', $p->estado->value);                                             // no pasa a Contactado
        $this->assertSame(today()->addDay()->toDateString(), $p->proximo_seguimiento->toDateString()); // se adelanta a mañana
        $this->assertSame($this->beto->id, $p->responsable_id);                                     // no se reasigna
        $c = $p->contactos()->firstOrFail();
        $this->assertSame('formulario_web', $c->medio->value);
        $this->assertNull($c->user_id);
        $this->assertStringContainsString('Volvió a escribir por el formulario web.', $c->resumen);
        $this->assertStringContainsString('¿Tienen novedades?', $c->resumen);

        // no cuenta como contacto del equipo
        $consulta = $svc->consultar($p);
        $this->assertSame(0, $consulta['total_contactos']);
        $this->assertSame(0, $consulta['dias_sin_contacto']);

        Mail::assertSent(AvisoFormularioWeb::class, fn ($m) => $m->hasTo('beto@interkambio.test') && $m->accion === 'mensaje_registrado');

        $this->actingAs($this->beto)->get("/prospectos/{$p->id}")->assertSee('Mensaje del cliente')->assertSee('¿Tienen novedades?');
    }

    public function test_mensaje_entrante_no_atrasa_un_seguimiento_mas_cercano(): void
    {
        $p = app(SeguimientoService::class)->crearProspecto(['nombre' => 'A', 'servicio' => 'seo', 'email' => 'a@b.pe',
            'proximo_seguimiento' => today()->toDateString()]);
        $this->enviar($this->cf7(['your-email' => 'a@b.pe']))->assertOk();
        $this->assertSame(today()->toDateString(), $p->fresh()->proximo_seguimiento->toDateString());
    }

    public function test_oportunidad_cerrada_no_se_reabre(): void
    {
        $svc = app(SeguimientoService::class);
        $p = $svc->crearProspecto(['nombre' => 'Diego', 'servicio' => 'marketing_digital', 'email' => 'dvega@vegarepuestos.pe']);
        $svc->marcarPerdido($p, 'Presupuesto muy bajo');

        $this->enviar($this->cf7(['your-email' => 'dvega@vegarepuestos.pe']))->assertOk()->assertJson(['accion' => 'mensaje_registrado']);

        $p->refresh();
        $this->assertSame('perdido', $p->estado->value);
        $this->assertNull($p->proximo_seguimiento);
        $this->assertSame(1, $p->contactos()->count());
        Mail::assertSent(AvisoFormularioWeb::class, fn ($m) => $m->hasTo('admin@interkambio.test'));
    }

    public function test_el_aviso_se_renderiza(): void
    {
        $this->enviar($this->cf7())->assertCreated();
        $correo = new AvisoFormularioWeb(Prospecto::firstOrFail(), 'creado', 'Cotización tienda online', 'Quiero vender libros');
        $correo->assertHasSubject('Nuevo prospecto desde la web: Carla Mendoza');
        $correo->assertSeeInHtml('Nuevo prospecto desde la web');
        $correo->assertSeeInHtml('Quiero vender libros');
        $correo->assertSeeInHtml('Ana');
    }

    public function test_el_equipo_no_puede_elegir_formulario_web_como_medio(): void
    {
        $p = app(SeguimientoService::class)->crearProspecto(['nombre' => 'A', 'servicio' => 'seo', 'email' => 'a@b.pe']);

        $this->actingAs($this->admin)->get("/prospectos/{$p->id}")->assertDontSee('value="formulario_web"', false);
        $this->post("/prospectos/{$p->id}/contactos", ['_form' => 'contacto', 'medio' => 'formulario_web', 'resumen' => 'x'])
            ->assertSessionHasErrorsIn('contacto', ['medio']);
        $this->assertSame(0, $p->contactos()->count());
    }

    public function test_texto_en_windows_1252_se_convierte_a_utf8(): void
    {
        $latin1 = mb_convert_encoding('Página para mi restaurante', 'Windows-1252', 'UTF-8');

        // formulario (application/x-www-form-urlencoded)
        $this->enviar($this->cf7(['your-subject' => $latin1]))->assertCreated();
        $notas = Prospecto::firstOrFail()->notas;
        $this->assertTrue(mb_check_encoding($notas, 'UTF-8'));
        $this->assertStringContainsString('Asunto: Página para mi restaurante', $notas);

        // JSON con bytes no UTF-8
        $cuerpo = '{"nombre":"Test","email":"t@ejemplo.pe","asunto":"'.$latin1.'"}';
        $this->call('POST', '/api/formulario', [], [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer '.self::TOKEN, 'CONTENT_TYPE' => 'application/json',
        ], $cuerpo)->assertCreated();
        $this->assertStringContainsString('Página', Prospecto::where('email', 't@ejemplo.pe')->value('notas'));
    }

    public function test_resolver_servicio(): void
    {
        $f = app(FormularioWebService::class);
        $this->assertSame('seo', $f->resolverServicio('Posicionamiento SEO')[0]->value);
        $this->assertSame('aplicacion_web', $f->resolverServicio('  APLICACIÓN web a medida ')[0]->value);
        $this->assertSame('tienda_virtual', $f->resolverServicio('tienda_virtual')[0]->value);
        [$s, $nota] = $f->resolverServicio(null);
        $this->assertSame('diseno_web', $s->value);
        $this->assertSame('Servicio por confirmar.', $nota);
    }
}
