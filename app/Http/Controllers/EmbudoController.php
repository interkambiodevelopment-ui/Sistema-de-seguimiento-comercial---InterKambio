<?php

namespace App\Http\Controllers;

use App\Models\Prospecto;
use App\Services\SeguimientoService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EmbudoController extends Controller
{
    public function __invoke(Request $request, SeguimientoService $svc): View
    {
        return view('embudo', $svc->resumenEmbudo(Prospecto::visiblesPara($request->user())));
    }
}
