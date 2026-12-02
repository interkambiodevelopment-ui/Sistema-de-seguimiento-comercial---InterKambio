<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Protege la ruta del formulario web con el token de config('seguimiento.formulario_web.token').
 * Se envía como "Authorization: Bearer <token>" (o en la cabecera X-Token).
 */
class VerificarTokenFormulario
{
    public function handle(Request $request, Closure $next): Response
    {
        $esperado = (string) config('seguimiento.formulario_web.token');
        if ($esperado === '') {
            return response()->json(['ok' => false, 'message' => 'La integración con el formulario web no está activada.'], 503);
        }
        $recibido = (string) ($request->bearerToken() ?? $request->header('X-Token', ''));
        if ($recibido === '' || ! hash_equals($esperado, $recibido)) {
            return response()->json(['ok' => false, 'message' => 'Token no válido.'], 401);
        }

        return $next($request);
    }
}
