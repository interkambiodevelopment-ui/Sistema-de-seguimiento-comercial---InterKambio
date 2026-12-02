<?php

/*
|--------------------------------------------------------------------------
| Plazos del seguimiento comercial
|--------------------------------------------------------------------------
| Ajuste aquí los días por defecto. Las claves de "dias_seguimiento" son los
| valores del enum App\Enums\Estado.
*/

return [

    // Primer seguimiento al registrar un prospecto si no se indica fecha (mañana).
    'dias_primer_contacto' => 1,

    // Días hasta el próximo seguimiento tras un contacto (o al reabrir) según el estado.
    'dias_seguimiento' => [
        'nuevo' => 1,
        'contactado' => 3,
        'cotizacion_enviada' => 2,
        'negociacion' => 2,
    ],

    // Plazo para un estado que no figure arriba.
    'dias_seguimiento_defecto' => 3,

    // Ventana de "próximos" recordatorios: desde mañana hasta hoy + N días.
    'dias_proximos' => (int) env('SEGUIMIENTO_DIAS_PROXIMOS', 3),

    // Una oportunidad abierta con más de N días sin contacto se marca "estancada".
    'dias_estancado' => (int) env('SEGUIMIENTO_DIAS_ESTANCADO', 7),

];
