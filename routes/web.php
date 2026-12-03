<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EmbudoController;
use App\Http\Controllers\InicioController;
use App\Http\Controllers\ProspectoController;
use App\Http\Controllers\SeguimientoController;
use App\Http\Controllers\UsuarioController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:10,1')->name('login.store');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/', InicioController::class)->name('inicio');
    Route::get('/embudo', EmbudoController::class)->name('embudo');
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    Route::get('/prospectos/exportar', [ProspectoController::class, 'exportar'])->name('prospectos.exportar');
    Route::resource('prospectos', ProspectoController::class)->parameters(['prospectos' => 'prospecto']);

    Route::post('/prospectos/{prospecto}/contactos', [SeguimientoController::class, 'contacto'])->name('prospectos.contacto');
    Route::patch('/prospectos/{prospecto}/reprogramar', [SeguimientoController::class, 'reprogramar'])->name('prospectos.reprogramar');
    Route::patch('/prospectos/{prospecto}/perdido', [SeguimientoController::class, 'perdido'])->name('prospectos.perdido');
    Route::patch('/prospectos/{prospecto}/responsable', [SeguimientoController::class, 'responsable'])->name('prospectos.responsable');
    Route::patch('/prospectos/{prospecto}/reabrir', [SeguimientoController::class, 'reabrir'])->name('prospectos.reabrir');

    Route::resource('usuarios', UsuarioController::class)->except('show')->parameters(['usuarios' => 'usuario']);
});
