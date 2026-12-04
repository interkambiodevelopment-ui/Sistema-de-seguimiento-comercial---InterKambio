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
 */
class CrearAdminCommand extends Command
{
    protected $signature = 'usuarios:admin
                            {--nombre= : Nombre completo}
                            {--email= : Correo con el que entrará}';

    protected $description = 'Crea un usuario administrador (pide la contraseña sin mostrarla)';

    public function handle(): int
    {
        $nombre = trim((string) ($this->option('nombre') ?: $this->ask('Nombre completo')));
        $email = mb_strtolower(trim((string) ($this->option('email') ?: $this->ask('Correo'))));
        $clave = (string) $this->secret('Contraseña (mínimo 8 caracteres; no se mostrará)');
        $repetida = (string) $this->secret('Repita la contraseña');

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

            return self::FAILURE;
        }

        User::create(['name' => $nombre, 'email' => $email, 'password' => $clave, 'rol' => Rol::Admin, 'email_verified_at' => now()]);
        $this->info("Administrador {$email} creado. Ya puede entrar al sistema.");

        return self::SUCCESS;
    }
}
