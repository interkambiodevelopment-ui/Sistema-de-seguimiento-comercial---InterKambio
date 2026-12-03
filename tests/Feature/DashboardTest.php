<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\DashboardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $lucia;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-02 10:00:00');
        $this->seed();
        $this->admin = User::where('email', 'admin@interkambio.test')->firstOrFail();
        $this->lucia = User::where('email', 'lucia@interkambio.test')->firstOrFail();
    }

    private function datos(array $filtros = [], ?User $u = null): array
    {
        return app(DashboardService::class)->generar($filtros, $u ?? $this->admin);
    }

    public function test_tarjetas_por_grupo_con_los_datos_de_ejemplo(): void
    {
        $t = $this->datos()['tarjetas'];

        $this->assertSame(2, $t['por_contactar']['cantidad']);   // consultora y correos
        $this->assertSame(6, $t['contactados']['cantidad']);
        $this->assertSame(2, $t['en_proceso']['cantidad']);      // librería (cotización) y energía (negociación)
        $this->assertSame(2, $t['vencidos']['cantidad']);        // uniformes y consultora
        $this->assertSame(1, $t['ganados']['cantidad']);
        $this->assertSame(1, $t['perdidos']['cantidad']);
        $this->assertSame(2400.0, $t['por_contactar']['valor']);  // 1800 + 600
    }

    public function test_los_mensajes_del_formulario_web_no_cuentan_como_contacto(): void
    {
        $svc = app(\App\Services\SeguimientoService::class);
        $p = \App\Models\Prospecto::where('email', 'rdelgado@delgadoing.pe')->firstOrFail();
        $svc->registrarMensajeEntrante($p, 'Hola, sigo interesada.');

        $t = $this->datos()['tarjetas'];
        $this->assertSame(2, $t['por_contactar']['cantidad']);
        $this->assertSame(6, $t['contactados']['cantidad']);
    }

    public function test_tiempos_promedio_y_evolucion_mensual(): void
    {
        $d = $this->datos();

        // registro → primer contacto: 1, 1, 1, 2, 10 y 3 días
        $this->assertSame(3.0, $d['tiempos']['respuesta']);
        $this->assertSame(6, $d['tiempos']['respuesta_n']);
        $this->assertSame(10.0, $d['tiempos']['cierre']);

        $this->assertCount(6, $d['evolucion']);                 // jul–dic 2026
        $nov = $d['evolucion'][4];
        $dic = $d['evolucion'][5];
        $this->assertSame([7, 1], [$nov['nuevos'], $nov['ganados']]);
        $this->assertSame([1, 0], [$dic['nuevos'], $dic['ganados']]);
    }

    public function test_rendimiento_por_vendedor_y_sin_asignar(): void
    {
        $filas = collect($this->datos()['vendedores'])->keyBy('nombre');

        $this->assertSame(4, $filas['Lucía Ramos']['asignados']);
        $this->assertSame(1, $filas['Lucía Ramos']['ganados']);
        $this->assertSame(100.0, $filas['Lucía Ramos']['tasa_cierre']);
        $this->assertSame(3, $filas['Martín Flores']['asignados']);
        $this->assertSame(0.0, $filas['Martín Flores']['tasa_cierre']);
        $this->assertSame(1, $filas['Sin asignar']['asignados']);
        $this->assertSame(1, $filas['Sin asignar']['por_contactar']);
        $this->assertFalse($filas->has('Administrador'));
    }

    public function test_filtros_por_servicio_origen_y_fecha(): void
    {
        $this->assertSame(2, $this->datos(['servicio' => 'diseno_web'])['filas']->count());
        $this->assertSame(2, $this->datos(['origen' => 'formulario_web'])['filas']->count());
        $this->assertSame(1, $this->datos(['responsable' => 'sin'])['filas']->count());
        // registrados del 25/11 en adelante: consultora, importadora y correos
        $this->assertSame(3, $this->datos(['desde' => '2026-11-25'])['filas']->count());
        $this->assertSame(1, $this->datos(['desde' => '2026-11-25', 'hasta' => '2026-11-26'])['filas']->count());
    }

    public function test_el_vendedor_solo_ve_lo_suyo_y_lo_no_asignado(): void
    {
        $d = $this->datos([], $this->lucia);

        $this->assertSame(5, $d['filas']->count());
        $this->assertEqualsCanonicalizing(['Lucía Ramos', 'Sin asignar'], collect($d['vendedores'])->pluck('nombre')->all());
    }

    public function test_pantalla_completa_y_tarjetas_que_llevan_a_prospectos(): void
    {
        $this->actingAs($this->admin)->get('/dashboard?servicio=diseno_web')->assertOk()
            ->assertSee('Dashboard')->assertSee('Por contactar')->assertSee('Rendimiento por vendedor')
            ->assertSee('Por estado')->assertSee('Tasa de cierre')
            ->assertSee('De dónde llegan')->assertSee('Servicios más pedidos')->assertSee('Nuevos y ganados por mes')
            ->assertSee('Tiempo de primera respuesta')
            ->assertDontSee('Todos los prospectos')                        // la tabla ya no está aquí
            // cada tarjeta abre la lista de Prospectos con el grupo y los mismos filtros
            ->assertSee('href="'.e(route('prospectos.index', ['servicio' => 'diseno_web', 'grupo' => 'por_contactar'])).'"', false);

        // valores inválidos se ignoran en vez de fallar
        $this->get('/dashboard?grupo=xx&servicio=yy&desde=ayer&responsable=abc')->assertOk();
    }

    public function test_por_estado_y_tasa_de_cierre(): void
    {
        $e = $this->datos()['por_estado'];

        $this->assertSame(2, $e['estados']['nuevo']['cantidad']);
        $this->assertSame(15000.0, $e['estados']['negociacion']['valor']);
        $this->assertSame(50.0, $e['tasa_cierre']);
        $this->actingAs($this->admin)->get('/dashboard')->assertSee('50%');
    }

    public function test_embudo_redirige_al_dashboard(): void
    {
        $this->actingAs($this->admin)->get('/embudo')->assertRedirect('/dashboard')->assertStatus(301);
        $this->get('/')->assertDontSee('>Embudo<', false);
    }

    public function test_el_vendedor_no_ve_el_filtro_de_responsable(): void
    {
        $this->actingAs($this->lucia)->get('/dashboard')->assertOk()
            ->assertDontSee('id="responsable"', false)
            ->assertDontSee('Martín Flores');
    }
}
