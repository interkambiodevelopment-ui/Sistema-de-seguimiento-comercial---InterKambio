<?php

namespace App\Services;

use App\Enums\Estado;
use App\Enums\Medio;
use App\Enums\Origen;
use App\Enums\Rol;
use App\Enums\Servicio;
use App\Models\Contacto;
use App\Models\HistorialEstado;
use App\Models\Prospecto;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Métricas del Dashboard. Todo se calcula sobre el mismo conjunto de prospectos
 * (visibles para el usuario y filtrados por fecha de registro, responsable, servicio y origen),
 * así cada bloque respeta los filtros. Los mensajes entrantes del formulario web no cuentan
 * como contacto del equipo.
 */
class DashboardService
{
    /** Grupos de las tarjetas (un prospecto puede estar en más de uno). */
    public const GRUPOS = [
        'por_contactar' => 'Por contactar',
        'contactados' => 'Contactados',
        'en_proceso' => 'En cotización o negociación',
        'vencidos' => 'Seguimiento vencido',
        'ganados' => 'Ganados',
        'perdidos' => 'Perdidos',
    ];

    public const DESCRIPCION_GRUPOS = [
        'por_contactar' => 'Abiertos y sin ningún contacto del equipo',
        'contactados' => 'Con al menos un contacto del equipo',
        'en_proceso' => 'Cotización enviada o negociación',
        'vencidos' => 'Abiertos con la fecha de seguimiento pasada',
        'ganados' => 'Cerrados como ganados',
        'perdidos' => 'Cerrados como perdidos',
    ];

    private const MAX_MESES = 24;

    public function __construct(private readonly SeguimientoService $svc) {}

    /**
     * @param  array{desde?: ?string, hasta?: ?string, responsable?: ?string, servicio?: ?string, origen?: ?string}  $f
     */
    public function generar(array $f, User $usuario, CarbonInterface|string|null $hoy = null): array
    {
        $hoy = $this->svc->hoy($hoy);
        $filas = $this->filas($f, $usuario, $hoy);

        return [
            'hoy' => $hoy,
            'filas' => $filas,
            'tarjetas' => $this->tarjetas($filas),
            'vendedores' => $this->porVendedor($filas, $usuario),
            'origenes' => $this->porOrigen($filas),
            'servicios' => $this->porServicio($filas),
            'evolucion' => $this->evolucion($filas, $f, $hoy),
            'tiempos' => $this->tiempos($filas),
        ];
    }

    /** Filas de un grupo (o todas), ordenadas por próximo seguimiento (sin fecha al final). */
    public function filasDeGrupo(Collection $filas, ?string $grupo): Collection
    {
        if ($grupo && isset(self::GRUPOS[$grupo])) {
            $filas = $filas->filter(fn (array $r) => $r['grupos'][$grupo]);
        }

        return $filas->sortBy(fn (array $r) => [
            $r['p']->proximo_seguimiento ? 0 : 1,
            $r['p']->proximo_seguimiento?->format('Ymd') ?? '',
            $r['p']->id,
        ])->values();
    }

    // ------------------------------------------------------------------ datos base

    /** @return Collection<int, array{p: Prospecto, contactos: int, primer: ?CarbonImmutable, ultimo: ?CarbonImmutable, ganado_en: ?CarbonImmutable, grupos: array<string, bool>}> */
    private function filas(array $f, User $usuario, CarbonImmutable $hoy): Collection
    {
        $q = Prospecto::query()->visiblesPara($usuario)->with('responsable');
        if (! empty($f['servicio'])) {
            $q->where('servicio', $f['servicio']);
        }
        if (! empty($f['origen'])) {
            $q->where('origen', $f['origen']);
        }
        if (! empty($f['responsable'])) {
            $f['responsable'] === 'sin' ? $q->whereNull('responsable_id') : $q->where('responsable_id', (int) $f['responsable']);
        }
        if (! empty($f['desde'])) {
            $q->whereDate('created_at', '>=', $f['desde']);
        }
        if (! empty($f['hasta'])) {
            $q->whereDate('created_at', '<=', $f['hasta']);
        }
        $prospectos = $q->get();
        $ids = $prospectos->pluck('id');

        // Contactos del equipo por prospecto: cantidad, primero y último
        $contactos = Contacto::query()->toBase()
            ->whereIn('prospecto_id', $ids)
            ->where('medio', '!=', Medio::FormularioWeb->value)
            ->groupBy('prospecto_id')
            ->get(['prospecto_id', DB::raw('COUNT(*) as n'), DB::raw('MIN(fecha) as primero'), DB::raw('MAX(fecha) as ultimo')])
            ->keyBy('prospecto_id');

        // Fecha en que se ganó (último paso a Ganado)
        $ganados = HistorialEstado::query()->toBase()
            ->whereIn('prospecto_id', $ids)
            ->where('estado_nuevo', Estado::Ganado->value)
            ->where(fn ($q) => $q->whereNull('estado_anterior')->orWhere('estado_anterior', '!=', Estado::Ganado->value))
            ->groupBy('prospecto_id')
            ->get(['prospecto_id', DB::raw('MAX(fecha) as fecha')])
            ->keyBy('prospecto_id');

        $fecha = fn (?string $v) => $v ? CarbonImmutable::parse($v)->startOfDay() : null;

        return $prospectos->map(function (Prospecto $p) use ($contactos, $ganados, $fecha, $hoy) {
            $c = $contactos->get($p->id);
            $n = (int) ($c->n ?? 0);
            $abierto = $p->estado->esAbierto();

            return [
                'p' => $p,
                'contactos' => $n,
                'primer' => $fecha($c->primero ?? null),
                'ultimo' => $fecha($c->ultimo ?? null),
                'ganado_en' => $p->estado === Estado::Ganado ? $fecha($ganados->get($p->id)->fecha ?? null) : null,
                'grupos' => [
                    'por_contactar' => $abierto && $n === 0,
                    'contactados' => $n > 0,
                    'en_proceso' => in_array($p->estado, [Estado::CotizacionEnviada, Estado::Negociacion], true),
                    'vencidos' => $abierto && $p->proximo_seguimiento && $p->proximo_seguimiento->lt($hoy),
                    'ganados' => $p->estado === Estado::Ganado,
                    'perdidos' => $p->estado === Estado::Perdido,
                ],
            ];
        })->values();
    }

    // ------------------------------------------------------------------ bloques

    private function tarjetas(Collection $filas): array
    {
        $out = [];
        foreach (array_keys(self::GRUPOS) as $g) {
            $del = $filas->filter(fn ($r) => $r['grupos'][$g]);
            $out[$g] = ['cantidad' => $del->count(), 'valor' => (float) $del->sum(fn ($r) => (float) $r['p']->valor_estimado)];
        }

        return $out;
    }

    private function porVendedor(Collection $filas, User $usuario): array
    {
        $grupos = $filas->groupBy(fn ($r) => $r['p']->responsable_id ?? 0);
        // El admin ve a todos los vendedores, aunque no tengan prospectos en el filtro
        $usuarios = $usuario->esAdmin()
            ? User::query()->where('rol', Rol::Vendedor->value)->orWhereIn('id', $grupos->keys())->orderBy('name')->get()
            : User::query()->whereIn('id', $grupos->keys()->push($usuario->id))->orderBy('name')->get();

        $filasVend = $usuarios->map(fn (User $u) => ['nombre' => $u->name, 'id' => $u->id] + $this->metricas($grupos->get($u->id, collect())));
        if ($grupos->has(0)) {
            $filasVend->push(['nombre' => 'Sin asignar', 'id' => 'sin'] + $this->metricas($grupos->get(0)));
        }

        return $filasVend->values()->all();
    }

    private function metricas(Collection $filas): array
    {
        $g = $filas->filter(fn ($r) => $r['grupos']['ganados'])->count();
        $per = $filas->filter(fn ($r) => $r['grupos']['perdidos'])->count();

        return [
            'asignados' => $filas->count(),
            'abiertos' => $filas->filter(fn ($r) => $r['p']->estado->esAbierto())->count(),
            'por_contactar' => $filas->filter(fn ($r) => $r['grupos']['por_contactar'])->count(),
            'vencidos' => $filas->filter(fn ($r) => $r['grupos']['vencidos'])->count(),
            'contactos' => (int) $filas->sum('contactos'),
            'ganados' => $g,
            'perdidos' => $per,
            'tasa_cierre' => ($g + $per) > 0 ? round(100 * $g / ($g + $per), 1) : null,
            'valor_ganado' => (float) $filas->filter(fn ($r) => $r['grupos']['ganados'])->sum(fn ($r) => (float) $r['p']->valor_estimado),
            'valor_abierto' => (float) $filas->filter(fn ($r) => $r['p']->estado->esAbierto())->sum(fn ($r) => (float) $r['p']->valor_estimado),
        ];
    }

    private function porOrigen(Collection $filas): array
    {
        $out = [];
        foreach (Origen::cases() as $o) {
            $del = $filas->filter(fn ($r) => $r['p']->origen === $o);
            if ($del->isNotEmpty()) {
                $out[] = ['origen' => $o] + $this->metricas($del);
            }
        }
        usort($out, fn ($a, $b) => $b['asignados'] <=> $a['asignados']);

        return $out;
    }

    private function porServicio(Collection $filas): array
    {
        $out = [];
        foreach (Servicio::cases() as $s) {
            $del = $filas->filter(fn ($r) => $r['p']->servicio === $s);
            if ($del->isNotEmpty()) {
                $out[] = ['servicio' => $s] + $this->metricas($del);
            }
        }
        usort($out, fn ($a, $b) => $b['asignados'] <=> $a['asignados']);

        return $out;
    }

    /** Prospectos registrados y ganados por mes (los 6 últimos meses, o el rango del filtro). */
    private function evolucion(Collection $filas, array $f, CarbonImmutable $hoy): array
    {
        $fin = (! empty($f['hasta']) ? CarbonImmutable::parse($f['hasta']) : $hoy)->startOfMonth();
        $inicio = ! empty($f['desde']) ? CarbonImmutable::parse($f['desde'])->startOfMonth() : $fin->subMonths(5);
        if ($inicio->gt($fin)) {
            $inicio = $fin;
        }
        if ($inicio->diffInMonths($fin) >= self::MAX_MESES) {
            $inicio = $fin->subMonths(self::MAX_MESES - 1);
        }

        $meses = [];
        for ($m = $inicio; $m->lte($fin); $m = $m->addMonth()) {
            $clave = $m->format('Y-m');
            $meses[$clave] = [
                'etiqueta' => rtrim($m->translatedFormat('M'), '.').' '.$m->format('Y'),
                'corta' => mb_convert_case(rtrim($m->translatedFormat('M'), '.'), MB_CASE_TITLE),
                'nuevos' => 0,
                'ganados' => 0,
            ];
        }
        foreach ($filas as $r) {
            $k = CarbonImmutable::instance($r['p']->created_at)->format('Y-m');
            if (isset($meses[$k])) {
                $meses[$k]['nuevos']++;
            }
            if ($r['ganado_en'] && isset($meses[$r['ganado_en']->format('Y-m')])) {
                $meses[$r['ganado_en']->format('Y-m')]['ganados']++;
            }
        }

        return array_values($meses);
    }

    /** Promedios en días: registro → primer contacto del equipo, y registro → ganado. */
    private function tiempos(Collection $filas): array
    {
        $dias = fn (CarbonInterface $a, CarbonInterface $b) => max(0, (int) round(
            ($b->copy()->startOfDay()->getTimestamp() - $a->copy()->startOfDay()->getTimestamp()) / 86400
        ));
        $respuesta = $filas->filter(fn ($r) => $r['primer'])->map(fn ($r) => $dias($r['p']->created_at, $r['primer']));
        $cierre = $filas->filter(fn ($r) => $r['ganado_en'])->map(fn ($r) => $dias($r['p']->created_at, $r['ganado_en']));

        return [
            'respuesta' => $respuesta->isEmpty() ? null : round($respuesta->avg(), 1),
            'respuesta_n' => $respuesta->count(),
            'cierre' => $cierre->isEmpty() ? null : round($cierre->avg(), 1),
            'cierre_n' => $cierre->count(),
        ];
    }
}
