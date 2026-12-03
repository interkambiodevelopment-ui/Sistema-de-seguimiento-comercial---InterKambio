<?php

namespace Tests\Feature;

use App\Models\Prospecto;
use App\Models\User;
use App\Services\DashboardService;
use App\Services\SeguimientoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * La lista de Prospectos es la única tabla de prospectos: tiene los grupos y filtros del Dashboard.
 */
class ProspectosListaTest extends TestCase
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

    private function ids(array $filtros, ?User $u = null): array
    {
        return app(SeguimientoService::class)->listar($filtros, $u ?? $this->admin)->pluck('id')->sort()->values()->all();
    }

    public function test_cada_grupo_coincide_con_la_tarjeta_del_dashboard(): void
    {
        foreach ([$this->admin, $this->lucia] as $u) {
            foreach ([[], ['servicio' => 'diseno_web'], ['desde' => '2026-11-20']] as $f) {
                $dash = app(DashboardService::class)->generar($f, $u);
                foreach (array_keys(SeguimientoService::GRUPOS) as $g) {
                    $esperados = $dash['filas']->filter(fn ($r) => $r['grupos'][$g])->map(fn ($r) => $r['p']->id)->sort()->values()->all();
                    $this->assertSame($esperados, $this->ids($f + ['grupo' => $g], $u), "grupo {$g} para {$u->name} con ".json_encode($f));
                }
            }
        }
    }

    public function test_por_contactar_ignora_los_mensajes_del_formulario_web(): void
    {
        $rosa = Prospecto::where('email', 'rdelgado@delgadoing.pe')->firstOrFail();
        app(SeguimientoService::class)->registrarMensajeEntrante($rosa, 'Sigo interesada');

        $this->assertContains($rosa->id, $this->ids(['grupo' => 'por_contactar']));
        $this->assertNotContains($rosa->id, $this->ids(['grupo' => 'contactados']));
    }

    public function test_pantalla_con_grupos_filtros_nuevos_y_columnas_de_contacto(): void
    {
        $this->actingAs($this->admin)->get('/prospectos')->assertOk()
            ->assertSee('Por contactar')->assertSee('Seguimiento vencido')
            ->assertSee('id="origen"', false)->assertSee('id="desde"', false)
            ->assertSee('Contactos')->assertSee('Último contacto')->assertSee('Nunca');

        $this->get('/prospectos?grupo=por_contactar')->assertOk()
            ->assertSee('Patricia Rojas')->assertSee('Rosa Delgado')
            ->assertDontSee('Carla Mendoza')->assertDontSee('Ana Torres')
            ->assertSeeInOrder(['2 resultados', '· Por contactar']);

        $this->get('/prospectos?grupo=vencidos&responsable=sin')->assertOk()
            ->assertSee('Patricia Rojas')->assertDontSee('Jorge Quispe');

        $this->get('/prospectos?origen=formulario_web')->assertOk()
            ->assertSee('Carla Mendoza')->assertSee('Diego Vega')->assertDontSee('Jorge Quispe');

        // valores inválidos se ignoran
        $this->get('/prospectos?grupo=xx&estado=yy&origen=zz&desde=ayer')->assertOk()->assertSee('8 resultados');
    }

    public function test_el_csv_respeta_el_grupo_e_incluye_los_contactos(): void
    {
        $csv = $this->actingAs($this->admin)->get('/prospectos/exportar?grupo=contactados')->streamedContent();

        $this->assertStringContainsString(',Contactos,"Último contacto",', $csv);
        $this->assertStringContainsString('Carla Mendoza', $csv);
        $this->assertStringNotContainsString('Patricia Rojas', $csv);   // por contactar
        $this->assertCount(7, explode("\n", trim($csv)));               // encabezado + 6 contactados
    }
}
