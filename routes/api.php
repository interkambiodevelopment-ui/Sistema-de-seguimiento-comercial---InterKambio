<?php

use App\Http\Controllers\Api\FormularioWebController;
use App\Http\Middleware\VerificarTokenFormulario;
use Illuminate\Support\Facades\Route;

/*
| Integración con el formulario de contacto de interkambio.pe.
| Ver docs/integracion-formulario.md
*/
Route::post('/formulario', FormularioWebController::class)
    ->middleware(['throttle:30,1', VerificarTokenFormulario::class])
    ->name('api.formulario');
