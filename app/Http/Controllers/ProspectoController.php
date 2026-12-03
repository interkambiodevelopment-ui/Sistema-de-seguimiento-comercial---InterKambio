<?php

namespace App\Http\Controllers;

use App\Enums\Estado;
use App\Http\Requests\StoreProspectoRequest;
use App\Http\Requests\UpdateProspectoRequest;
use App\Models\Prospecto;
use App\Models\User;
use App\Services\SeguimientoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProspectoController extends Controller
{
    public function __construct(private SeguimientoService $svc) {}

    /** Filtros admitidos en la lista y en la exportación. */
    private function filtros(Request $request): array
    {
        $comunes = DashboardController::filtros($request);   // mismos nombres y saneado que el Dashboard

        return [
            'texto' => trim((string) $request->query('q', '')),
            'servicio' => (string) ($comunes['servicio'] ?? ''),
            'estado' => (string) (Estado::tryFrom((string) $request->query('estado', ''))?->value ?? ''),
            'responsable' => (string) ($comunes['responsable'] ?? ''),
            'origen' => (string) ($comunes['origen'] ?? ''),
            'desde' => (string) ($comunes['desde'] ?? ''),
            'hasta' => (string) ($comunes['hasta'] ?? ''),
            'grupo' => (string) ($comunes['grupo'] ?? ''),
        ];
    }

    public function index(Request $request): View
    {
        $filtros = $this->filtros($request);

        return view('prospectos.index', [
            'prospectos' => $this->svc->listar($filtros, $request->user())->paginate(20)->withQueryString(),
            'filtros' => $filtros,
            'usuarios' => User::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function exportar(Request $request): StreamedResponse
    {
        $consulta = $this->svc->listar($this->filtros($request), $request->user());
        $nombre = 'prospectos-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($consulta) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM para que Excel lea bien las tildes
            fputcsv($out, ['ID', 'Nombre', 'Empresa', 'Teléfono', 'Correo', 'Servicio', 'Origen', 'Valor estimado (S/)',
                'Estado', 'Próximo seguimiento', 'Hora', 'Responsable', 'Contactos', 'Último contacto', 'Motivo de pérdida', 'Registrado']);
            foreach ($consulta->lazy(200) as $p) {
                fputcsv($out, [
                    $p->id, $p->nombre, $p->empresa, $p->telefono, $p->email, $p->servicio->label(), $p->origen->label(),
                    number_format((float) $p->valor_estimado, 2, '.', ''), $p->estado->label(),
                    $p->proximo_seguimiento?->toDateString(), $p->hora_seguimiento ? substr($p->hora_seguimiento, 0, 5) : null, $p->responsable?->name,
                    $p->contactos_equipo, $p->ultimo_contacto_equipo ? substr((string) $p->ultimo_contacto_equipo, 0, 10) : null, $p->motivo_perdida,
                    $p->created_at?->toDateString(),
                ]);
            }
            fclose($out);
        }, $nombre, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function create(Request $request): View
    {
        return view('prospectos.create', [
            'usuarios' => User::orderBy('name')->get(['id', 'name']),
            'puedeAsignar' => $request->user()->can('asignar', Prospecto::class),
        ]);
    }

    public function store(StoreProspectoRequest $request): RedirectResponse
    {
        $user = $request->user();
        $datos = $request->validated();
        // El vendedor queda como responsable de lo que registra; el admin elige (o deja sin asignar).
        $datos['responsable_id'] = $user->can('asignar', Prospecto::class) ? ($datos['responsable_id'] ?? null) : $user->id;

        $p = $this->svc->crearProspecto($datos, $user);
        $this->svc->avisarAsignacion($p, null, $user);

        return redirect()->route('prospectos.show', $p)->with('ok', "Prospecto #{$p->id} {$p->nombre} registrado.");
    }

    public function show(Prospecto $prospecto): View
    {
        $this->authorize('view', $prospecto);

        return view('prospectos.show', $this->svc->consultar($prospecto));
    }

    public function edit(Request $request, Prospecto $prospecto): View
    {
        $this->authorize('update', $prospecto);

        return view('prospectos.edit', [
            'prospecto' => $prospecto,
            'usuarios' => User::orderBy('name')->get(['id', 'name']),
            // Una venta ganada o perdida ya finalizó: su responsable no cambia
            'puedeAsignar' => $request->user()->can('asignar', Prospecto::class) && $prospecto->estado->esAbierto(),
        ]);
    }

    public function update(UpdateProspectoRequest $request, Prospecto $prospecto): RedirectResponse
    {
        $datos = $request->validated();
        if (! $request->user()->can('asignar', Prospecto::class) || $prospecto->estado->esCerrado()) {
            unset($datos['responsable_id']);
        } else {
            $datos['responsable_id'] = $datos['responsable_id'] ?? null;
        }
        $this->svc->actualizarProspecto($prospecto, $datos, $request->user());

        return redirect()->route('prospectos.show', $prospecto)->with('ok', 'Datos del prospecto actualizados.');
    }

    public function destroy(Prospecto $prospecto): RedirectResponse
    {
        $this->authorize('delete', $prospecto);
        $nombre = $prospecto->nombre;
        $this->svc->eliminarProspecto($prospecto);

        return redirect()->route('prospectos.index')->with('ok', "Prospecto {$nombre} eliminado.");
    }
}
