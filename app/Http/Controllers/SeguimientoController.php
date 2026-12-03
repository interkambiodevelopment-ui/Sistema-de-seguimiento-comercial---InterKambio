<?php

namespace App\Http\Controllers;

use App\Http\Requests\MarcarPerdidoRequest;
use App\Http\Requests\ReabrirRequest;
use App\Http\Requests\ReprogramarRequest;
use App\Http\Requests\StoreContactoRequest;
use App\Models\Prospecto;
use App\Services\SeguimientoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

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
        $msg = $seg ? 'Contacto registrado. Próximo seguimiento: '.fecha_corta($seg).'.'
            : 'Contacto registrado. La oportunidad quedó como Ganada.';

        return redirect()->route('prospectos.show', $prospecto)->with('ok', $msg);
    }

    public function reprogramar(ReprogramarRequest $request, Prospecto $prospecto): RedirectResponse
    {
        $this->svc->reprogramar($prospecto, $request->validated('proximo_seguimiento'));

        return redirect()->route('prospectos.show', $prospecto)
            ->with('ok', 'Seguimiento reprogramado para el '.fecha_corta($prospecto->fresh()->proximo_seguimiento).'.');
    }

    public function perdido(MarcarPerdidoRequest $request, Prospecto $prospecto): RedirectResponse
    {
        $this->svc->marcarPerdido($prospecto, $request->validated('motivo'), $request->user());

        return redirect()->route('prospectos.show', $prospecto)->with('ok', 'Oportunidad marcada como Perdida.');
    }

    /** Solo el admin: asignar o cambiar el responsable desde la ficha. */
    public function responsable(Request $request, Prospecto $prospecto): RedirectResponse
    {
        $this->authorize('asignar', Prospecto::class);
        $datos = $request->validateWithBag('responsable', [
            'responsable_id' => ['nullable', 'integer', 'exists:users,id'],
        ], ['responsable_id.exists' => 'El responsable elegido no existe.']);

        $cambio = $this->svc->asignarResponsable($prospecto, $datos['responsable_id'] ?? null, $request->user());
        $nombre = $prospecto->fresh('responsable')->responsable?->name;

        return redirect()->route('prospectos.show', $prospecto)->with('ok', ! $cambio
            ? 'El responsable no cambió.'
            : ($nombre ? "Ahora el responsable es {$nombre}." : 'El prospecto quedó sin responsable.'));
    }

    public function reabrir(ReabrirRequest $request, Prospecto $prospecto): RedirectResponse
    {
        $this->svc->reabrir($prospecto, $request->validated('estado'), $request->user());
        $p = $prospecto->fresh();

        return redirect()->route('prospectos.show', $prospecto)
            ->with('ok', "Oportunidad reabierta como {$p->estado->label()}. Seguimiento: ".fecha_corta($p->proximo_seguimiento).'.');
    }
}
