<?php

namespace App\Console\Commands;

use App\Enums\Rol;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/**
 * Crea un administrador (pensado para el primer acceso en producción). La contraseña se pide
 * sin mostrarse en pantalla y no queda en el historial de la terminal.
 *
 * Con --inicial no pregunta nada: toma los datos de ADMIN_INICIAL_* del .env y solo crea el
 * administrador si todavía no existe ninguno (para el deploy de cPanel, que no tiene terminal).
 */
class CrearAdminCommand extends Command
{
    protected $signature = 'usuarios:admin
                            {--nombre= : Nombre completo}
                            {--email= : Correo con el que entrará}
                            {--inicial : Sin preguntas: usa ADMIN_INICIAL_* del .env si aún no hay administradores}';

    protected $description = 'Crea un usuario administrador (pide la contraseña sin mostrarla)';

    public function handle(): int
    {
        return $this->option('inicial') ? $this->inicial() : $this->interactivo();
    }

    private function interactivo(): int
    {
        $nombre = trim((string) ($this->option('nombre') ?: $this->ask('Nombre completo')));
        $email = mb_strtolower(trim((string) ($this->option('email') ?: $this->ask('Correo'))));
        $clave = (string) $this->secret('Contraseña (mínimo 8 caracteres; no se mostrará)');
        $repetida = (string) $this->secret('Repita la contraseña');

        if (! $this->crear($nombre, $email, $clave, $repetida)) {
            return self::FAILURE;
        }
        $this->info("Administrador {$email} creado. Ya puede entrar al sistema.");

        return self::SUCCESS;
    }

    private function inicial(): int
    {
        if (User::where('rol', Rol::Admin)->exists()) {
            $this->info('Ya existe un administrador; no se crea otro.');

            return self::SUCCESS;
        }

        $datos = (array) config('seguimiento.admin_inicial');
        $nombre = trim((string) ($datos['nombre'] ?? ''));
        $email = mb_strtolower(trim((string) ($datos['email'] ?? '')));
        $clave = (string) ($datos['password'] ?? '');

        if ($nombre === '' && $email === '' && $clave === '') {
            $this->warn('No hay administradores y ADMIN_INICIAL_NOMBRE, ADMIN_INICIAL_EMAIL y ADMIN_INICIAL_PASSWORD están vacíos en .env: no se crea ninguno.');

            return self::SUCCESS;
        }

        if (! $this->crear($nombre, $email, $clave, $clave)) {
            return self::FAILURE;
        }
        $this->info("Administrador {$email} creado. Borre ADMIN_INICIAL_PASSWORD del .env.");

        return self::SUCCESS;
    }

    private function crear(string $nombre, string $email, string $clave, string $repetida): bool
    {
        $v = Validator::make(
            ['name' => $nombre, 'email' => $email, 'password' => $clave, 'password_confirmation' => $repetida],
            [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email', 'max:255', 'unique:users,email'],
                'password' => ['required', 'confirmed', Password::min(8)],
            ],
        );
        if ($v->fails()) {
            foreach ($v->errors()->all() as $error) {
                $this->error($error);
            }

            return false;
        }

        User::create(['name' => $nombre, 'email' => $email, 'password' => $clave, 'rol' => Rol::Admin, 'email_verified_at' => now()]);

        return true;
    }
}
