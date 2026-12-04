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

    /*
    | Botón de WhatsApp en la ficha (enlace wa.me, sin API).
    | Mensaje que se escribe por defecto; se puede editar en WhatsApp antes de enviarlo.
    | Marcadores: :nombre, :empresa, :servicio, :usuario
    */
    'whatsapp_mensaje' => 'Hola :nombre, le saluda :usuario de Interkambio. Le escribo para dar seguimiento a su consulta sobre :servicio.',

    // Código de país que se antepone a los celulares de 9 dígitos (Perú).
    'whatsapp_codigo_pais' => '51',

    /*
    | Integración con el formulario de contacto de interkambio.pe (POST /api/formulario).
    | Sin token configurado, la integración está desactivada (responde 503).
    | Genere un token largo y aleatorio:  php -r "echo bin2hex(random_bytes(24)), PHP_EOL;"
    */
    'formulario_web' => [
        'token' => env('FORMULARIO_WEB_TOKEN'),
        // Servicio que se asigna cuando el formulario no indica uno válido (valor del enum Servicio).
        'servicio_defecto' => env('FORMULARIO_WEB_SERVICIO', 'diseno_web'),
    ],

    /*
    | Primer administrador para hostings sin terminal (deploy de cPanel):
    | "php artisan usuarios:admin --inicial" lo crea con estos datos solo si aún no hay
    | ningún administrador. Después de entrar, borre ADMIN_INICIAL_PASSWORD del .env.
    */
    'admin_inicial' => [
        'nombre' => env('ADMIN_INICIAL_NOMBRE'),
        'email' => env('ADMIN_INICIAL_EMAIL'),
        'password' => env('ADMIN_INICIAL_PASSWORD'),
    ],

];
