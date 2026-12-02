<?php

namespace Tests\Unit;

use App\Exceptions\ReglaNegocioException;
use App\Models\HistorialEstado;
use App\Models\User;
use App\Services\SeguimientoService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Reglas del prompt que no estaban cubiertas por las 17 pruebas del prototipo.
 */
class SeguimientoServiceExtraTest extends TestCase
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

    private function nuevo(array $extra = [])
    {
        return $this->svc->crearProspecto(['nombre' => 'A', 'servicio' => 'diseno_web', 'telefono' => '987654321'] + $extra, null, $this->hoy);
    }

    public function test_valor_negativo_y_seguimiento_pasado_se_rechazan(): void
    {
        $this->expectException(ReglaNegocioException::class);
        $this->nuevo(['valor_estimado' => -5]);
    }

    public function test_primer_seguimiento_no_puede_ser_anterior_a_hoy(): void
    {
        $this->expectExceptionMessage('anterior a hoy');
        $this->nuevo(['proximo_seguimiento' => '2026-12-01']);
    }

    public function test_reprogramar_rechaza_fecha_pasada_y_oportunidad_cerrada(): void
    {
        $p = $this->nuevo();
        $this->svc->reprogramar($p, '2026-12-10', $this->hoy);
        $this->assertSame('2026-12-10', $p->fresh()->proximo_seguimiento->toDateString());

        try {
            $this->svc->reprogramar($p, '2026-12-01', $this->hoy);
            $this->fail('Debió rechazar la fecha pasada');
        } catch (ReglaNegocioException $e) {
            $this->assertStringContainsString('anterior a hoy', $e->getMessage());
        }

        $this->svc->marcarPerdido($p, 'Sin respuesta', null, $this->hoy);
        $this->expectExceptionMessage('cerrada');
        $this->svc->reprogramar($p, '2026-12-10', $this->hoy);
    }

    public function test_perdido_no_se_marca_desde_el_contacto(): void
    {
        $p = $this->nuevo();
        $this->expectExceptionMessage('Perdido');
        $this->svc->registrarContacto($p, ['medio' => 'llamada', 'resumen' => 'x', 'nuevo_estado' => 'perdido'], null, $this->hoy);
    }

    public function test_reabrir_usa_plazo_segun_estado_y_exige_estado_abierto(): void
    {
        $p = $this->nuevo();
        $this->svc->registrarContacto($p, ['medio' => 'reunion', 'resumen' => 'Cierre', 'nuevo_estado' => 'ganado'], null, $this->hoy);
        $this->svc->reabrir($p, 'negociacion', null, $this->hoy);
        $p->refresh();
        $this->assertSame('negociacion', $p->estado->value);
        $this->assertSame('2026-12-04', $p->proximo_seguimiento->toDateString()); // +2

        $this->expectExceptionMessage('no está cerrada');
        $this->svc->reabrir($p, 'contactado', null, $this->hoy);
    }

    public function test_historial_guarda_el_usuario(): void
    {
        $u = User::factory()->create();
        $p = $this->svc->crearProspecto(['nombre' => 'A', 'servicio' => 'seo', 'email' => 'a@b.pe'], $u, $this->hoy);
        $this->svc->registrarContacto($p, ['medio' => 'correo', 'resumen' => 'Hola'], $u, $this->hoy);
        $this->assertSame(2, HistorialEstado::where('user_id', $u->id)->count());
        $this->assertSame($u->id, $p->contactos()->first()->user_id);
    }

    public function test_editar_prospecto_controla_duplicados_excepto_el_mismo(): void
    {
        $a = $this->nuevo(['email' => 'a@x.pe']);
        $b = $this->svc->crearProspecto(['nombre' => 'B', 'servicio' => 'seo', 'telefono' => '911222333'], null, $this->hoy);

        $this->svc->actualizarProspecto($a, ['nombre' => 'A editado', 'servicio' => 'seo', 'telefono' => '+51 987 654 321', 'email' => 'A@x.pe']);
        $this->assertSame('A editado', $a->fresh()->nombre);

        $this->expectExceptionMessage('teléfono');
        $this->svc->actualizarProspecto($b, ['nombre' => 'B', 'servicio' => 'seo', 'telefono' => '987654321']);
    }
}
