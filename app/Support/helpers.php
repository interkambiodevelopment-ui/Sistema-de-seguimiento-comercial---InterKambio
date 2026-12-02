<?php

use Carbon\CarbonInterface;

if (! function_exists('soles')) {
    /** Formatea un monto en soles: S/ 4,500.00 */
    function soles(float|int|string|null $valor): string
    {
        return 'S/ '.number_format((float) $valor, 2, '.', ',');
    }
}

if (! function_exists('fecha_corta')) {
    /** Formatea una fecha como dd/mm/aaaa (o un guion si está vacía). */
    function fecha_corta(?CarbonInterface $fecha): string
    {
        return $fecha ? $fecha->format('d/m/Y') : '—';
    }
}
