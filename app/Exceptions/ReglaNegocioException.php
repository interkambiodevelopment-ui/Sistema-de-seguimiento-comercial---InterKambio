<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Se lanza cuando una operación incumple una regla de negocio del seguimiento comercial.
 * El mensaje está en español y se puede mostrar tal cual al usuario.
 * $campo indica a qué campo del formulario corresponde el error (si aplica).
 */
class ReglaNegocioException extends RuntimeException
{
    public function __construct(string $mensaje, public readonly ?string $campo = null)
    {
        parent::__construct($mensaje);
    }
}
