<?php

use App\Exceptions\ReglaNegocioException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('inicio'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Una regla de negocio incumplida vuelve al formulario con el mensaje en español
        // y conserva lo escrito. El campo oculto "_form" indica el formulario (bolsa de errores).
        $exceptions->render(function (ReglaNegocioException $e, Request $request) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
            }
            $bolsa = (string) $request->input('_form', 'default');

            return back()
                ->withInput($request->except(['password', 'password_confirmation']))
                ->withErrors([$e->campo ?? 'general' => $e->getMessage()], $bolsa)
                ->with('error', $e->getMessage());
        });
    })->create();
