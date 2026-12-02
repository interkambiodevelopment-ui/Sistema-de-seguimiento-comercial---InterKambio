<?php

namespace Tests\Feature;

use App\Models\Contacto;
use App\Models\HistorialEstado;
use App\Models\Prospecto;
use App\Models\User;
use App\Services\SeguimientoService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_crea_usuarios_y_los_8_prospectos_con_recordatorios_de_cada_tipo(): void
    {
        $this->seed(DatabaseSeeder::class);

        $admin = User::where('email', 'admin@interkambio.test')->firstOrFail();
        $this->assertTrue($admin->esAdmin());
        $this->assertTrue(Hash::check(DatabaseSeeder::CLAVE_DEMO, $admin->password));
        $this->assertSame(2, User::where('rol', 'vendedor')->count());

        $this->assertSame(8, Prospecto::count());
        $this->assertSame(1, Prospecto::whereNull('responsable_id')->count());
        $this->assertSame(10, Contacto::count());
        $this->assertGreaterThan(8, HistorialEstado::count());

        $r = app(SeguimientoService::class)->recordatorios();
        $this->assertCount(2, $r['vencidos']);
        $this->assertCount(2, $r['hoy']);
        $this->assertCount(2, $r['proximos']);
        $this->assertSame(1, Prospecto::where('estado', 'ganado')->count());
        $this->assertSame(1, Prospecto::where('estado', 'perdido')->count());
    }

    public function test_seeder_se_puede_ejecutar_dos_veces_sin_duplicar(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(3, User::count());
        $this->assertSame(8, Prospecto::count());
    }
}
