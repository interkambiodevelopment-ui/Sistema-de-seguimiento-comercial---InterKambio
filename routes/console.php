<?php

use Illuminate\Support\Facades\Schedule;

/*
| Recordatorios diarios por correo: lunes a viernes a las 8:00 (hora de Lima).
| En el hosting basta con un cron cada minuto:  * * * * * php /ruta/al/proyecto/artisan schedule:run
*/
Schedule::command('seguimiento:recordatorios --enviar')
    ->weekdays()
    ->at('08:00')
    ->timezone('America/Lima')
    ->withoutOverlapping();
