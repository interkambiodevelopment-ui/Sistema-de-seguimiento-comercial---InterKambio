<?php

namespace Tests\Unit;

use App\Exceptions\ReglaNegocioException;
use App\Models\Prospecto;
use App\Services\Recordatorio;
use App\Services\SeguimientoService;
use Carbon\CarbonImmutable;
use Database\Seeders\DatosDemo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Port de referencia/interkambio_crm/test_crm.py (17 pruebas) con fecha fija 2026-12-02.
 */
class SeguimientoServiceTest extends TestCase
{
    use RefreshDatabase;

    private SeguimientoService $svc;

    private CarbonImmutable $hoy;

    protected function setUp(): void
    {
        parent::setUp();
        $this->svc = new SeguimientoService;
        $this->hoy = CarbonImmutable::create(2026, 12, 2);
    }

    private function d(int $n): string
    {
        return $this->hoy->addDays($n)->toDateString();
    }

    private function crear(array $datos): Prospecto
    {
        return $this->svc->crearProspecto($datos, null, $this->hoy);
    }

    private function p(int|Prospecto $id): Prospecto
    {
        return $id instanceof Prospecto ? $id : Prospecto::findOrFail($id);
    }

    /** @param list<Recordatorio> $lista */
    private function empresas(array $lista): array
    {
        $out = array_map(fn (Recordatorio $r) => $r->prospecto->empresa, $lista);
        sort($out);

        return $out;
    }

    private function esperaError(callable $fn, ?string $contiene = null): void
    {
        try {
            $fn();
        } catch (ReglaNegocioException $e) {
            if ($contiene !== null) {
                $this->assertStringContainsString($contiene, $e->getMessage());
            }
            $this->addToAssertionCount(1);

            return;
        }
        $this->fail('Se esperaba ReglaNegocioException'.($contiene ? " ($contiene)" : ''));
    }

    // ---- 1. Registro
    public function test_registrar_prospecto_nuevo(): void
    {
        $p = $this->crear(['nombre' => 'Carla', 'servicio' => 'tienda_virtual', 'telefono' => '987654321']);
        $c = $this->svc->consultar($p, $this->hoy);
        $this->assertSame('nuevo', $c['prospecto']->estado->value);
        $this->assertSame($this->d(1), $c['prospecto']->proximo_seguimiento->toDateString()); // primer contacto: mañana
        $this->assertSame('nuevo', $c['historial'][0]->estado_nuevo->value);
    }

    public function test_validaciones_registro(): void
    {
        $this->esperaError(fn () => $this->crear(['nombre' => '', 'servicio' => 'diseno_web', 'telefono' => '1']));
        $this->esperaError(fn () => $this->crear(['nombre' => 'X', 'servicio' => 'servicio_inexistente', 'telefono' => '1']));
        $this->esperaError(fn () => $this->crear(['nombre' => 'X', 'servicio' => 'diseno_web']));                 // sin teléfono ni correo
        $this->esperaError(fn () => $this->crear(['nombre' => 'X', 'servicio' => 'diseno_web', 'email' => 'no-es-correo']));
    }

    public function test_detecta_duplicados(): void
    {
        $this->crear(['nombre' => 'A', 'servicio' => 'diseno_web', 'telefono' => '987 654 321', 'email' => 'a@x.pe']);
        $this->esperaError(fn () => $this->crear(['nombre' => 'B', 'servicio' => 'diseno_web', 'email' => 'A@X.pe']), 'correo');
        $this->esperaError(fn () => $this->crear(['nombre' => 'B', 'servicio' => 'diseno_web', 'telefono' => '+51 987654321']), 'teléfono');
    }

    // ---- 2. Clasificación
    public function test_clasificacion_por_servicio(): void
    {
        DatosDemo::cargar($this->svc, $this->hoy);
        $web = $this->svc->listar(['servicio' => 'diseno_web'])->pluck('empresa')->sort()->values()->all();
        $this->assertSame(['Grupo IEC', 'Uniformes Andinos SAC'], $web);
        $res = $this->svc->resumenEmbudo();
        $this->assertSame(8, array_sum($res['por_servicio']));
        $this->assertSame(1, $res['por_servicio']['tienda_virtual']);
    }

    // ---- 3. Contactos
    public function test_contacto_avanza_estado_y_programa_seguimiento(): void
    {
        $p = $this->crear(['nombre' => 'A', 'servicio' => 'diseno_web', 'telefono' => '911']);
        $seg = $this->svc->registrarContacto($p, ['medio' => 'llamada', 'resumen' => 'Primer contacto'], null, $this->hoy);
        $c = $this->svc->consultar($p, $this->hoy);
        $this->assertSame('contactado', $c['prospecto']->estado->value);   // Nuevo -> Contactado automático
        $this->assertSame($this->d(3), $seg->toDateString());              // fecha por defecto
        $this->assertSame(1, $c['total_contactos']);
        $this->assertSame('contactado', $c['historial'][0]->estado_nuevo->value);
    }

    public function test_contacto_con_fecha_elegida(): void
    {
        $p = $this->crear(['nombre' => 'A', 'servicio' => 'diseno_web', 'telefono' => '911']);
        $this->svc->registrarContacto($p, ['medio' => 'whatsapp', 'resumen' => 'Envié info', 'proximo_seguimiento' => $this->d(10)], null, $this->hoy);
        $this->assertSame($this->d(10), $this->svc->consultar($p, $this->hoy)['prospecto']->proximo_seguimiento->toDateString());
    }

    public function test_reglas_de_fechas_en_contacto(): void
    {
        $p = $this->crear(['nombre' => 'A', 'servicio' => 'diseno_web', 'telefono' => '911']);
        $this->esperaError(fn () => $this->svc->registrarContacto($p, ['medio' => 'llamada', 'resumen' => 'x', 'proximo_seguimiento' => $this->d(0)], null, $this->hoy)); // seguimiento <= contacto
        $this->esperaError(fn () => $this->svc->registrarContacto($p, ['medio' => 'llamada', 'resumen' => 'x', 'fecha' => $this->d(2)], null, $this->hoy));               // contacto futuro
        $this->esperaError(fn () => $this->svc->registrarContacto($p, ['medio' => 'llamada', 'resumen' => ' '], null, $this->hoy));                                      // sin resumen
    }

    // ---- 4. Cierre
    public function test_ganado_limpia_seguimiento_y_bloquea_contactos(): void
    {
        $p = $this->crear(['nombre' => 'A', 'servicio' => 'diseno_web', 'telefono' => '911']);
        $this->svc->registrarContacto($p, ['medio' => 'reunion', 'resumen' => 'Cierre', 'nuevo_estado' => 'ganado'], null, $this->hoy);
        $c = $this->svc->consultar($p, $this->hoy);
        $this->assertNull($c['prospecto']->proximo_seguimiento);
        $this->assertSame('Ganado', $c['situacion']);
        $this->esperaError(fn () => $this->svc->registrarContacto($p, ['medio' => 'llamada', 'resumen' => 'otra vez'], null, $this->hoy));
    }

    public function test_perdido_exige_motivo(): void
    {
        $p = $this->crear(['nombre' => 'A', 'servicio' => 'diseno_web', 'telefono' => '911']);
        $this->esperaError(fn () => $this->svc->cambiarEstado($p, 'perdido', '', null, $this->hoy));
        $this->svc->cambiarEstado($p, 'perdido', 'Sin presupuesto', null, $this->hoy);
        $c = $this->svc->consultar($p, $this->hoy);
        $this->assertSame('Sin presupuesto', $c['prospecto']->motivo_perdida);
        $this->assertNull($c['prospecto']->proximo_seguimiento);
    }

    public function test_reabrir_oportunidad_reprograma(): void
    {
        $p = $this->crear(['nombre' => 'A', 'servicio' => 'diseno_web', 'telefono' => '911']);
        $this->svc->cambiarEstado($p, 'perdido', 'x', null, $this->hoy);
        $this->svc->cambiarEstado($p, 'contactado', '', null, $this->hoy);
        $this->assertSame($this->d(3), $this->svc->consultar($p, $this->hoy)['prospecto']->proximo_seguimiento->toDateString());
    }

    // ---- 5. Recordatorios
    public function test_recordatorios_con_datos_de_ejemplo(): void
    {
        $ids = DatosDemo::cargar($this->svc, $this->hoy);
        $r = $this->svc->recordatorios($this->hoy, 3);
        $this->assertSame(['Rojas & Asociados Contadores', 'Uniformes Andinos SAC'], $this->empresas($r['vencidos']));
        $this->assertSame(['Delgado Ingeniería', 'Librería Book Lovers'], $this->empresas($r['hoy']));
        $this->assertSame(['Beltec Energía', 'Chevere Imports'], $this->empresas($r['proximos']));
        $this->assertSame([], $r['sin_seguimiento']);
        // los cerrados nunca generan recordatorios
        $todos = array_map(fn (Recordatorio $x) => $x->prospecto->id, [...$r['vencidos'], ...$r['hoy'], ...$r['proximos']]);
        $this->assertNotContains($ids['ganado'], $todos);
        $this->assertNotContains($ids['perdido'], $todos);
        // orden: el más atrasado primero
        $this->assertSame('Uniformes Andinos SAC', $r['vencidos'][0]->prospecto->empresa);
    }

    public function test_recordatorio_desaparece_al_registrar_contacto(): void
    {
        $ids = DatosDemo::cargar($this->svc, $this->hoy);
        $pid = $ids['uniformes'];                                                // estaba vencido
        $this->svc->registrarContacto($this->p($pid), ['medio' => 'llamada', 'resumen' => 'Se habló con Jorge'], null, $this->hoy);
        $r = $this->svc->recordatorios($this->hoy);
        $this->assertNotContains($pid, array_map(fn (Recordatorio $x) => $x->prospecto->id, $r['vencidos']));
        $this->assertSame($this->d(3), $this->svc->consultar($this->p($pid), $this->hoy)['prospecto']->proximo_seguimiento->toDateString());
    }

    public function test_recordatorios_cambian_con_el_paso_del_tiempo(): void
    {
        DatosDemo::cargar($this->svc, $this->hoy);
        $r = $this->svc->recordatorios($this->hoy->addDays(5));
        $this->assertGreaterThanOrEqual(5, count($r['vencidos']));             // nadie fue contactado en 5 días
    }

    public function test_estancados(): void
    {
        DatosDemo::cargar($this->svc, $this->hoy);
        $r = $this->svc->recordatorios($this->hoy);
        $this->assertContains('Rojas & Asociados Contadores',
            array_merge($this->empresas($r['estancados']), $this->empresas($r['vencidos'])));
    }

    // ---- 6. Consulta de estado
    public function test_consultar_estado_oportunidad(): void
    {
        $ids = DatosDemo::cargar($this->svc, $this->hoy);
        $c = $this->svc->consultar($this->p($ids['libreria']), $this->hoy);
        $this->assertSame('cotizacion_enviada', $c['prospecto']->estado->value);
        $this->assertSame(3, $c['total_contactos']);
        $this->assertSame($this->d(-3), $c['ultimo_contacto']->toDateString());
        $this->assertSame(3, $c['dias_sin_contacto']);
        $this->assertSame('Seguimiento HOY', $c['situacion']);
        $this->assertSame(['cotizacion_enviada', 'contactado', 'nuevo'],
            $c['historial']->map(fn ($h) => $h->estado_nuevo->value)->all());
        $v = $this->svc->consultar($this->p($ids['uniformes']), $this->hoy);
        $this->assertStringContainsString('VENCIDO', $v['situacion']);
        $this->assertSame('Presupuesto muy bajo', $this->svc->consultar($this->p($ids['perdido']), $this->hoy)['prospecto']->motivo_perdida);
    }

    public function test_embudo_y_tasa_cierre(): void
    {
        DatosDemo::cargar($this->svc, $this->hoy);
        $res = $this->svc->resumenEmbudo();
        $this->assertSame(1, $res['por_estado']['ganado']['cantidad']);
        $this->assertSame(1, $res['por_estado']['perdido']['cantidad']);
        $this->assertSame(50.0, $res['tasa_cierre']);
        $this->assertEquals(15000, $res['por_estado']['negociacion']['valor']);
    }

    public function test_busqueda_por_texto(): void
    {
        DatosDemo::cargar($this->svc, $this->hoy);
        $this->assertCount(1, $this->svc->listar(['texto' => 'beltec'])->get());
        $this->assertCount(6, $this->svc->listar(['solo_abiertos' => true])->get());
    }
}
