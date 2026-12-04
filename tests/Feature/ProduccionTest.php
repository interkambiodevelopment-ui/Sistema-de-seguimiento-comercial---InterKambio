<?php

namespace Tests\Feature;

use App\Models\Prospecto;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ProduccionTest extends TestCase
{
    use RefreshDatabase;

    public function test_el_seeder_de_demo_no_corre_en_produccion(): void
    {
        $this->app['env'] = 'production';

        $this->artisan('db:seed', ['--force' => true])->assertSuccessful();

        $this->assertSame(0, User::count());
        $this->assertSame(0, Prospecto::count());
    }

    public function test_crear_admin_pide_la_clave_sin_mostrarla(): void
    {
        $this->artisan('usuarios:admin')
            ->expectsQuestion('Nombre completo', 'José Pérez')
            ->expectsQuestion('Correo', 'Jose@Interkambio.pe')
            ->expectsQuestion('Contraseña (mínimo 8 caracteres; no se mostrará)', 'clave-segura-1')
            ->expectsQuestion('Repita la contraseña', 'clave-segura-1')
            ->expectsOutput('Administrador jose@interkambio.pe creado. Ya puede entrar al sistema.')
            ->assertSuccessful();

        $u = User::where('email', 'jose@interkambio.pe')->firstOrFail();
        $this->assertTrue($u->esAdmin());
        $this->assertTrue(Hash::check('clave-segura-1', $u->password));

        $this->post('/login', ['email' => 'jose@interkambio.pe', 'password' => 'clave-segura-1'])->assertRedirect('/');
    }

    public function test_crear_admin_valida_los_datos(): void
    {
        User::factory()->create(['email' => 'ya@interkambio.pe']);

        $this->artisan('usuarios:admin', ['--nombre' => 'X', '--email' => 'ya@interkambio.pe'])
            ->expectsQuestion('Contraseña (mínimo 8 caracteres; no se mostrará)', 'corta')
            ->expectsQuestion('Repita la contraseña', 'otra')
            ->assertFailed();

        $this->assertSame(1, User::count());
    }

    private function adminInicial(?string $nombre, ?string $email, ?string $clave): void
    {
        config(['seguimiento.admin_inicial' => ['nombre' => $nombre, 'email' => $email, 'password' => $clave]]);
    }

    public function test_admin_inicial_se_crea_desde_el_env_sin_preguntas(): void
    {
        $this->adminInicial('José Pérez', 'Jose@Interkambio.pe', 'clave-segura-1');

        $this->artisan('usuarios:admin', ['--inicial' => true])
            ->expectsOutput('Administrador jose@interkambio.pe creado. Borre ADMIN_INICIAL_PASSWORD del .env.')
            ->assertSuccessful();

        $u = User::where('email', 'jose@interkambio.pe')->firstOrFail();
        $this->assertTrue($u->esAdmin());
        $this->assertTrue(Hash::check('clave-segura-1', $u->password));
    }

    public function test_admin_inicial_no_hace_nada_si_ya_hay_un_administrador(): void
    {
        User::factory()->admin()->create(['email' => 'jefe@interkambio.pe']);
        $this->adminInicial('Otro', 'otro@interkambio.pe', 'clave-segura-1');

        // Se ejecuta en cada deploy: no debe crear otro admin ni fallar.
        $this->artisan('usuarios:admin', ['--inicial' => true])
            ->expectsOutput('Ya existe un administrador; no se crea otro.')
            ->assertSuccessful();

        $this->assertSame(1, User::count());
    }

    public function test_admin_inicial_sin_datos_no_falla_el_deploy(): void
    {
        $this->adminInicial(null, null, null);

        $this->artisan('usuarios:admin', ['--inicial' => true])->assertSuccessful();

        $this->assertSame(0, User::count());
    }

    public function test_admin_inicial_valida_los_datos(): void
    {
        $this->adminInicial('José', 'no-es-correo', 'corta');

        $this->artisan('usuarios:admin', ['--inicial' => true])->assertFailed();

        $this->assertSame(0, User::count());
    }
}
