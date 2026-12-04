<?php

namespace Database\Seeders;

use App\Enums\Rol;
use App\Models\Prospecto;
use App\Models\User;
use App\Services\SeguimientoService;
use Illuminate\Database\Seeder;

/**
 * Datos de demostración: SOLO PARA DESARROLLO.
 * Crea un administrador, dos vendedores y los 8 prospectos de ejemplo con fechas relativas a hoy.
 * Las contraseñas de demostración están en el README; cámbielas o elimine estos usuarios en producción.
 */
class DatabaseSeeder extends Seeder
{
    public const CLAVE_DEMO = 'demo12345';

    public function run(SeguimientoService $svc): void
    {
        // Nunca en producción: crearía un administrador con una contraseña publicada en el README.
        if (app()->isProduction()) {
            $this->command?->error('Los datos de demostración no se cargan en producción. Para el primer administrador use: php artisan usuarios:admin');

            return;
        }

        $admin = $this->usuario('Administrador', 'admin@interkambio.test', Rol::Admin);
        $lucia = $this->usuario('Lucía Ramos', 'lucia@interkambio.test', Rol::Vendedor);
        $martin = $this->usuario('Martín Flores', 'martin@interkambio.test', Rol::Vendedor);

        if (Prospecto::exists()) {
            $this->command?->warn('Ya hay prospectos en la base de datos; no se cargan los de ejemplo.');

            return;
        }

        // "consultora" queda sin responsable: la ven todos y su recordatorio va a los admin.
        DatosDemo::cargar($svc, null, [
            'libreria' => $lucia, 'uniformes' => $lucia, 'energia' => $lucia, 'ganado' => $lucia,
            'importadora' => $martin, 'perdido' => $martin, 'correos' => $martin,
        ]);

        $this->command?->info("Datos de ejemplo cargados. Admin: {$admin->email} · contraseña de demo: ".self::CLAVE_DEMO);
    }

    private function usuario(string $nombre, string $email, Rol $rol): User
    {
        return User::firstOrCreate(['email' => $email], [
            'name' => $nombre,
            'rol' => $rol,
            'password' => self::CLAVE_DEMO,
            'email_verified_at' => now(),
        ]);
    }
}
