<?php

namespace App\Http\Controllers;

use App\Http\Requests\MarcarPerdidoRequest;
use App\Http\Requests\ReabrirRequest;
use App\Http\Requests\ReprogramarRequest;
use App\Http\Requests\StoreContactoRequest;
use App\Models\Prospecto;
use App\Services\SeguimientoService;
use Illuminate\Http\RedirectResponse;

/**
 * Acciones de seguimiento sobre una oportunidad: registrar contacto, reprogramar,
 * marcar como perdido y reabrir. Los permisos los resuelven los Form Requests (Policy).
 */
class SeguimientoController extends Controller
{
    public function __construct(private SeguimientoService $svc) {}

    public function contacto(StoreContactoRequest $request, Prospecto $prospecto): RedirectResponse
    {
        $seg = $this->svc->registrarContacto($prospecto, $request->validated(), $request->user());
        $msg = $seg ? self::frase('Contacto registrado. Próximo seguimiento: '.seguimiento_texto($seg, $prospecto->fresh()->hora_seguimiento))
            : 'Contacto registrado. La oportunidad quedó como Ganada.';

        return redirect()->route('prospectos.show', $prospecto)->with('ok', $msg);
    }

    public function reprogramar(ReprogramarRequest $request, Prospecto $prospecto): RedirectResponse
    {
        $this->svc->reprogramar($prospecto, $request->validated('proximo_seguimiento'), null, $request->validated('hora_seguimiento'));
        $p = $prospecto->fresh();

        return redirect()->route('prospectos.show', $prospecto)
            ->with('ok', self::frase('Seguimiento reprogramado para el '.seguimiento_texto($p->proximo_seguimiento, $p->hora_seguimiento)));
    }

    public function perdido(MarcarPerdidoRequest $request, Prospecto $prospecto): RedirectResponse
    {
        $this->svc->marcarPerdido($prospecto, $request->validated('motivo'), $request->user());

        return redirect()->route('prospectos.show', $prospecto)->with('ok', 'Oportunidad marcada como Perdida.');
    }

    public function reabrir(ReabrirRequest $request, Prospecto $prospecto): RedirectResponse
    {
        $this->svc->reabrir($prospecto, $request->validated('estado'), $request->user());
        $p = $prospecto->fresh();

        return redirect()->route('prospectos.show', $prospecto)
            ->with('ok', "Oportunidad reabierta como {$p->estado->label()}. Seguimiento: ".fecha_corta($p->proximo_seguimiento).'.');
    }

    /** Cierra la frase con punto sin duplicarlo ("… 3:30 p. m." ya termina en punto). */
    private static function frase(string $texto): string
    {
        return str_ends_with($texto, '.') ? $texto : $texto.'.';
    }
}
