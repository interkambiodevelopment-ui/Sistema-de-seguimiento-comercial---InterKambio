<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\FormularioWebRequest;
use App\Services\FormularioWebService;
use Illuminate\Http\JsonResponse;

/** Recibe las solicitudes del formulario de contacto de interkambio.pe. */
class FormularioWebController extends Controller
{
    public function __invoke(FormularioWebRequest $request, FormularioWebService $formulario): JsonResponse
    {
        $r = $formulario->recibir($request->validated());

        return response()->json([
            'ok' => true,
            'accion' => $r['accion'],
            'prospecto_id' => $r['prospecto']->id,
        ], $r['accion'] === 'creado' ? 201 : 200);
    }
}
