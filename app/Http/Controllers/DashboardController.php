<?php

namespace App\Http\Controllers;

use App\Enums\Origen;
use App\Enums\Servicio;
use App\Models\User;
use App\Services\DashboardService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;

class DashboardController extends Controller
{
    private const POR_PAGINA = 15;

    public function __invoke(Request $request, DashboardService $dash): View
    {
        $filtros = $this->filtros($request);
        $datos = $dash->generar($filtros, $request->user());

        $lista = $dash->filasDeGrupo($datos['filas'], $filtros['grupo']);
        $pagina = LengthAwarePaginator::resolveCurrentPage();
        $tabla = new LengthAwarePaginator(
            $lista->forPage($pagina, self::POR_PAGINA)->values(), $lista->count(), self::POR_PAGINA, $pagina,
            ['path' => $request->url(), 'query' => $request->query()],
        );

        return view('dashboard', $datos + [
            'filtros' => $filtros,
            'tabla' => $tabla,
            'usuarios' => User::orderBy('name')->get(['id', 'name']),
        ]);
    }

    /** Filtros saneados: lo que no es válido se ignora. */
    private function filtros(Request $request): array
    {
        $fecha = function (string $campo) use ($request): ?string {
            $v = (string) $request->query($campo, '');

            return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) !== false ? $v : null;
        };
        $responsable = (string) $request->query('responsable', '');
        $grupo = (string) $request->query('grupo', '');

        return [
            'desde' => $fecha('desde'),
            'hasta' => $fecha('hasta'),
            'responsable' => ($responsable === 'sin' || ctype_digit($responsable)) ? $responsable : null,
            'servicio' => Servicio::tryFrom((string) $request->query('servicio', ''))?->value,
            'origen' => Origen::tryFrom((string) $request->query('origen', ''))?->value,
            'grupo' => isset(DashboardService::GRUPOS[$grupo]) ? $grupo : null,
        ];
    }
}
