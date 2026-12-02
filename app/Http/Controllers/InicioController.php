<?php

namespace App\Http\Controllers;

use App\Models\Prospecto;
use App\Services\SeguimientoService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class InicioController extends Controller
{
    public function __invoke(Request $request, SeguimientoService $svc): View
    {
        $user = $request->user();
        $grupos = $svc->recordatorios(null, null, Prospecto::visiblesPara($user));
        $abiertas = Prospecto::visiblesPara($user)->abiertos();

        return view('inicio', [
            'hoy' => $svc->hoy(),
            'grupos' => $grupos,
            'totalAbiertas' => (clone $abiertas)->count(),
            'valorEnCurso' => (float) (clone $abiertas)->sum('valor_estimado'),
            'embudo' => $svc->resumenEmbudo(Prospecto::visiblesPara($user)),
            'diasProximos' => (int) config('seguimiento.dias_proximos'),
            'diasEstancado' => (int) config('seguimiento.dias_estancado'),
        ]);
    }
}
