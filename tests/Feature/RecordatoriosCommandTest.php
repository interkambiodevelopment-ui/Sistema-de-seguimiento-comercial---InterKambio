<?php

namespace Tests\Feature;

use App\Mail\RecordatoriosDiarios;
use App\Models\User;
use App\Services\SeguimientoService;
use Carbon\CarbonImmutable;
use Database\Seeders\DatosDemo;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class RecordatoriosCommandTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $ana;

    private User $beto;

    private User $sinNada;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create(['name' => 'Admin', 'email' => 'admin@interkambio.test']);
        $this->ana = User::factory()->create(['name' => 'Ana Vendedora', 'email' => 'ana@interkambio.test']);
        $this->beto = User::factory()->create(['name' => 'Beto Vendedor', 'email' => 'beto@interkambio.test']);
        $this->sinNada = User::factory()->create(['name' => 'Sin Prospectos', 'email' => 'nada@interkambio.test']);

        // consultora (vencido) queda sin responsable → va a los admin
        DatosDemo::cargar(app(SeguimientoService::class), CarbonImmutable::create(2026, 12, 2), [
            'libreria' => $this->ana, 'uniformes' => $this->ana, 'energia' => $this->ana, 'ganado' => $this->ana,
            'importadora' => $this->beto, 'correos' => $this->beto, 'perdido' => $this->beto,
        ]);
    }

    public function test_imprime_el_reporte_del_dia_sin_enviar_correos(): void
    {
        Mail::fake();

        $this->artisan('seguimiento:recordatorios', ['--fecha' => '2026-12-02'])
            ->expectsOutputToContain('RECORDATORIOS DE SEGUIMIENTO · 02/12/2026')
            ->expectsOutputToContain('[VENCIDOS] (2)')
            ->expectsOutputToContain('[PARA HOY] (2)')
            ->expectsOutputToContain('[PRÓXIMOS 3 DÍAS] (2)')
            ->expectsOutputToContain('Uniformes Andinos SAC')
            ->assertSuccessful();

        Mail::assertNothingSent();
    }

    public function test_enviar_manda_un_correo_por_responsable_y_los_sin_asignar_a_los_admin(): void
    {
        Mail::fake();

        $this->artisan('seguimiento:recordatorios', ['--enviar' => true, '--fecha' => '2026-12-02'])
            ->expectsOutputToContain('Correo enviado a Ana Vendedora')
            ->assertSuccessful();

        Mail::assertSent(RecordatoriosDiarios::class, 3);

        // Ana: uniformes (vencido), librería (hoy), Beltec (próximo)
        Mail::assertSent(RecordatoriosDiarios::class, function (RecordatoriosDiarios $m) {
            if (! $m->hasTo('ana@interkambio.test')) {
                return false;
            }
            $empresas = fn ($g) => array_map(fn ($r) => $r->prospecto->empresa, $m->grupos[$g]);

            return $empresas('vencidos') === ['Uniformes Andinos SAC']
                && $empresas('hoy') === ['Librería Book Lovers']
                && $empresas('proximos') === ['Beltec Energía']
                && $m->total() === 3;
        });
        // Beto: Delgado (hoy) y Chevere (próximo)
        Mail::assertSent(RecordatoriosDiarios::class, fn (RecordatoriosDiarios $m) => $m->hasTo('beto@interkambio.test') && $m->total() === 2);
        // Admin: el prospecto sin responsable (Rojas & Asociados, vencido)
        Mail::assertSent(RecordatoriosDiarios::class, function (RecordatoriosDiarios $m) {
            return $m->hasTo('admin@interkambio.test') && $m->total() === 1
                && $m->grupos['vencidos'][0]->prospecto->empresa === 'Rojas & Asociados Contadores';
        });
        // Quien no tiene pendientes no recibe correo
        Mail::assertNotSent(RecordatoriosDiarios::class, fn (RecordatoriosDiarios $m) => $m->hasTo('nada@interkambio.test'));
    }

    public function test_el_correo_se_renderiza_en_espanol(): void
    {
        $grupos = app(SeguimientoService::class)->recordatorios('2026-12-02');
        $correo = new RecordatoriosDiarios($this->admin, [
            'vencidos' => $grupos['vencidos'], 'hoy' => $grupos['hoy'], 'proximos' => [], 'estancados' => [],
        ], CarbonImmutable::create(2026, 12, 2));

        $correo->assertHasSubject('Recordatorios de seguimiento · 02/12/2026 · 2 vencido(s)');
        $correo->assertSeeInHtml('Hola, Admin');
        $correo->assertSeeInHtml('Vencidos (2)');
        $correo->assertSeeInHtml('Jorge Quispe');
        $correo->assertSeeInHtml('d de retraso');
        $correo->assertDontSeeInHtml('Próximos');
    }

    public function test_fecha_invalida_se_rechaza(): void
    {
        $this->artisan('seguimiento:recordatorios', ['--fecha' => '02/12/2026'])->assertFailed();
    }

    public function test_esta_programado_los_dias_laborables_a_las_8_hora_de_lima(): void
    {
        $evento = collect(app(Schedule::class)->events())
            ->first(fn ($e) => str_contains($e->command, 'seguimiento:recordatorios --enviar'));

        $this->assertNotNull($evento, 'El comando no está en el scheduler');
        $this->assertSame('0 8 * * 1-5', $evento->expression);
        $this->assertSame('America/Lima', $evento->timezone);
    }
}
