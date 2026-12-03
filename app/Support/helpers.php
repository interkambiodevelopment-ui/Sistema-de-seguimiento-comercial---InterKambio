<?php

use Carbon\CarbonInterface;

if (! function_exists('soles')) {
    /** Monto en soles: S/ 4,500 (sin decimales si es entero) o S/ 1,250.50 */
    function soles(float|int|string|null $valor): string
    {
        $v = (float) $valor;
        $decimales = fmod($v, 1.0) == 0.0 ? 0 : 2;

        return 'S/ '.number_format($v, $decimales, '.', ',');
    }
}

if (! function_exists('fecha_corta')) {
    /** Fecha como dd/mm/aaaa (o un guion si está vacía). */
    function fecha_corta(?CarbonInterface $fecha): string
    {
        return $fecha ? $fecha->format('d/m/Y') : '—';
    }
}

if (! function_exists('hora_corta')) {
    /** "14:30" o "14:30:00" → "2:30 p. m."; vacío → "" */
    function hora_corta(?string $hora): string
    {
        if (! $hora || ! preg_match('/^(\d{1,2}):(\d{2})/', $hora, $m)) {
            return '';
        }
        $h = (int) $m[1];

        return (($h % 12) ?: 12).':'.$m[2].($h < 12 ? ' a. m.' : ' p. m.');
    }
}

if (! function_exists('seguimiento_texto')) {
    /** Fecha del seguimiento con su hora, si la tiene: "04/12/2026 · 10:30 a. m." */
    function seguimiento_texto(?CarbonInterface $fecha, ?string $hora = null): string
    {
        if (! $fecha) {
            return '—';
        }
        $h = hora_corta($hora);

        return fecha_corta($fecha).($h !== '' ? ' · '.$h : '');
    }
}

if (! function_exists('iniciales')) {
    /** Iniciales para el avatar: "Carla Mendoza" → CM, "Administrador" → AD. */
    function iniciales(?string $nombre): string
    {
        $palabras = preg_split('/\s+/u', trim((string) $nombre), -1, PREG_SPLIT_NO_EMPTY) ?: ['?'];
        $ini = count($palabras) >= 2
            ? mb_substr($palabras[0], 0, 1).mb_substr($palabras[1], 0, 1)
            : mb_substr($palabras[0], 0, 2);

        return mb_strtoupper($ini);
    }
}

if (! function_exists('dias_texto')) {
    /** "1 día" / "3 días" */
    function dias_texto(int $n): string
    {
        return $n === 1 ? '1 día' : "{$n} días";
    }
}

if (! function_exists('hace_texto')) {
    /** "hoy" / "hace 1 día" / "hace 6 días" */
    function hace_texto(int $dias): string
    {
        return $dias <= 0 ? 'hoy' : 'hace '.dias_texto($dias);
    }
}

if (! function_exists('porcentaje')) {
    /** 50.0 → "50%", 33.3 → "33.3%", null → "—" */
    function porcentaje(?float $valor): string
    {
        if ($valor === null) {
            return '—';
        }

        return (fmod($valor, 1.0) == 0.0 ? number_format($valor, 0) : number_format($valor, 1)).'%';
    }
}

if (! function_exists('frase_resumen')) {
    /** Convierte un resumen en continuación de frase: "No respondió." → "no respondió." */
    function frase_resumen(?string $texto): string
    {
        $t = trim((string) $texto);
        if ($t === '') {
            return '';
        }
        $t = mb_strtolower(mb_substr($t, 0, 1)).mb_substr($t, 1);

        return preg_match('/[.!?…]$/u', $t) ? $t : $t.'.';
    }
}
