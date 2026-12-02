<?php

namespace App\Services;

use App\Models\Prospecto;
use Carbon\CarbonImmutable;

/**
 * Una oportunidad pendiente de seguimiento, con los datos calculados al momento.
 */
final class Recordatorio
{
    public function __construct(
        public readonly Prospecto $prospecto,
        public readonly CarbonImmutable $ultimoContacto,
        public readonly int $diasSinContacto,
        /** Días de atraso respecto al seguimiento (negativo = faltan días). Null si no hay fecha. */
        public readonly ?int $diasRetraso,
        /** Resumen del último contacto del equipo (null si nunca hubo contacto). */
        public readonly ?string $ultimoResumen = null,
    ) {}

    public function nuncaContactado(): bool
    {
        return $this->ultimoResumen === null;
    }
}
