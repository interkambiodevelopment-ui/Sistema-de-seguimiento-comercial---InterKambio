@extends('layouts.app')

@use('App\Services\DashboardService')

@section('titulo', 'Dashboard')

@php
    $base = array_filter($filtros, fn ($v) => $v !== null && $v !== '');
    $sinGrupo = array_diff_key($base, ['grupo' => 1]);
    $hayFiltros = (bool) $sinGrupo;
    $maxEstado = max(1, collect($por_estado['estados'])->max('cantidad'));
    $maxMes = max(1, collect($evolucion)->max(fn ($m) => max($m['nuevos'], $m['ganados'])));
    $maxOrigen = max(1, collect($origenes)->max('asignados'));
    $maxServicio = max(1, collect($servicios)->max('asignados'));
    $esAdmin = auth()->user()->esAdmin();
@endphp

@section('contenido')
<div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-4">
    <div>
        <h1 class="ik-title">Dashboard</h1>
        <div class="ik-subtitle mt-1">
            {{ $filas->count() }} {{ $filas->count() === 1 ? 'prospecto' : 'prospectos' }}
            @if ($filtros['desde'] || $filtros['hasta'])
                registrados
                @if ($filtros['desde']) desde el {{ fecha_corta(\Carbon\CarbonImmutable::parse($filtros['desde'])) }} @endif
                @if ($filtros['hasta']) hasta el {{ fecha_corta(\Carbon\CarbonImmutable::parse($filtros['hasta'])) }} @endif
            @else
                en total
            @endif
        </div>
    </div>
</div>

{{-- Filtros --}}
<form method="GET" action="{{ route('dashboard') }}" class="card card-body mb-4">
    <div class="row g-2 align-items-end">
        <div class="col-6 col-md-2">
            <label class="form-label" for="desde">Registrados desde</label>
            <input type="date" id="desde" name="desde" value="{{ $filtros['desde'] }}" class="form-control">
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label" for="hasta">Hasta</label>
            <input type="date" id="hasta" name="hasta" value="{{ $filtros['hasta'] }}" class="form-control">
        </div>
        @if ($esAdmin)
            <div class="col-md-2">
                <label class="form-label" for="responsable">Responsable</label>
                <select id="responsable" name="responsable" class="form-select">
                    <option value="">Todos</option>
                    <option value="sin" @selected($filtros['responsable'] === 'sin')>Sin asignar</option>
                    @foreach ($usuarios as $u)
                        <option value="{{ $u->id }}" @selected($filtros['responsable'] === (string) $u->id)>{{ $u->name }}</option>
                    @endforeach
                </select>
            </div>
        @endif
        <div class="col-md-2">
            <label class="form-label" for="servicio">Servicio</label>
            <select id="servicio" name="servicio" class="form-select">
                <option value="">Todos</option>
                @foreach (App\Enums\Servicio::opciones() as $valor => $etiqueta)
                    <option value="{{ $valor }}" @selected($filtros['servicio'] === $valor)>{{ $etiqueta }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label" for="origen">Origen</label>
            <select id="origen" name="origen" class="form-select">
                <option value="">Todos</option>
                @foreach (App\Enums\Origen::opciones() as $valor => $etiqueta)
                    <option value="{{ $valor }}" @selected($filtros['origen'] === $valor)>{{ $etiqueta }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-2 d-flex gap-2">
            <button class="btn btn-primary flex-fill">Filtrar</button>
            @if ($hayFiltros)<a href="{{ route('dashboard') }}" class="btn btn-claro">Limpiar</a>@endif
        </div>
    </div>
</form>

{{-- Tarjetas por grupo: al hacer clic se abre la lista de Prospectos con ese grupo y los mismos filtros --}}
<div class="row g-3 mb-4">
    @foreach (DashboardService::GRUPOS as $clave => $nombre)
        <div class="col-6 col-md-4 col-xl-2">
            <a href="{{ route('prospectos.index', $sinGrupo + ['grupo' => $clave]) }}"
               class="card ik-grupo ik-grupo-{{ $clave }}" title="Ver estos prospectos en la lista">
                <div class="nombre">{{ $nombre }}</div>
                <div class="cifra my-1">{{ $tarjetas[$clave]['cantidad'] }}</div>
                <div class="desc">{{ DashboardService::DESCRIPCION_GRUPOS[$clave] }}</div>
                <div class="valor">{{ soles($tarjetas[$clave]['valor']) }} <span class="float-end">Ver &rarr;</span></div>
            </a>
        </div>
    @endforeach
</div>

{{-- Por estado (antes en la pestaña Embudo) --}}
<div class="row g-4 mb-4">
    <div class="col-lg-8">
        <div class="card overflow-hidden h-100">
            <div class="card-body pb-2"><div class="card-title-ik mb-0">Por estado</div></div>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>Estado</th><th style="width:40%"></th><th class="text-end">Cantidad</th><th class="text-end">Valor estimado</th></tr></thead>
                    <tbody>
                    @foreach ($por_estado['estados'] as $fila)
                        <tr>
                            <td><a href="{{ route('prospectos.index', $sinGrupo + ['estado' => $fila['estado']->value]) }}" class="text-reset">@include('partials.estado', ['estado' => $fila['estado']])</a></td>
                            <td>
                                <div class="ik-barra" role="img" aria-label="{{ $fila['estado']->label() }}: {{ $fila['cantidad'] }}">
                                    <span style="width: {{ round(100 * $fila['cantidad'] / $maxEstado) }}%; @if ($fila['estado'] === App\Enums\Estado::Perdido) background: var(--ik-red); @endif"></span>
                                </div>
                            </td>
                            <td class="text-end">{{ $fila['cantidad'] }}</td>
                            <td class="text-end text-nowrap">{{ soles($fila['valor']) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card ik-hero h-100">
            <div class="card-body">
                <div class="ik-hero-label">Tasa de cierre · ganados / (ganados + perdidos)</div>
                <div class="ik-hero-monto my-1">{{ porcentaje($por_estado['tasa_cierre']) }}</div>
                <div class="ik-hero-pie">
                    {{ $por_estado['ganados'] }} {{ $por_estado['ganados'] === 1 ? 'ganada' : 'ganadas' }} ·
                    {{ $por_estado['perdidos'] }} {{ $por_estado['perdidos'] === 1 ? 'perdida' : 'perdidas' }}
                </div>
            </div>
        </div>
    </div>
</div>

{{-- Rendimiento por vendedor --}}
<div class="card overflow-hidden mb-4">
    <div class="card-body pb-2"><div class="card-title-ik mb-0">Rendimiento por vendedor</div></div>
    <div class="table-responsive">
        <table class="table">
            <thead>
            <tr>
                <th>Responsable</th>
                <th class="text-end">Prospectos</th>
                <th class="text-end">Abiertos</th>
                <th class="text-end">Por contactar</th>
                <th class="text-end">Vencidos</th>
                <th class="text-end">Contactos</th>
                <th class="text-end">Ganados</th>
                <th class="text-end">Perdidos</th>
                <th class="text-end">Tasa de cierre</th>
                <th class="text-end">Valor abierto</th>
                <th class="text-end">Valor ganado</th>
            </tr>
            </thead>
            <tbody>
            @forelse ($vendedores as $v)
                <tr>
                    <td>
                        <div class="d-flex align-items-center gap-2">
                            <span class="ik-avatar ik-avatar-sm">{{ $v['id'] === 'sin' ? '—' : iniciales($v['nombre']) }}</span>
                            @if ($esAdmin)
                                <a href="{{ route('dashboard', array_diff_key($base, ['responsable' => 1]) + ['responsable' => $v['id']]) }}" class="fw-semibold text-reset">{{ $v['nombre'] }}</a>
                            @else
                                <span class="fw-semibold">{{ $v['nombre'] }}</span>
                            @endif
                        </div>
                    </td>
                    <td class="text-end">{{ $v['asignados'] }}</td>
                    <td class="text-end">{{ $v['abiertos'] }}</td>
                    <td class="text-end">{{ $v['por_contactar'] }}</td>
                    <td class="text-end">@if ($v['vencidos'])<span class="ik-pill ik-pill-danger">{{ $v['vencidos'] }}</span>@else 0 @endif</td>
                    <td class="text-end">{{ $v['contactos'] }}</td>
                    <td class="text-end">{{ $v['ganados'] }}</td>
                    <td class="text-end">{{ $v['perdidos'] }}</td>
                    <td class="text-end fw-semibold">{{ porcentaje($v['tasa_cierre']) }}</td>
                    <td class="text-end text-nowrap">{{ soles($v['valor_abierto']) }}</td>
                    <td class="text-end text-nowrap">{{ soles($v['valor_ganado']) }}</td>
                </tr>
            @empty
                <tr><td colspan="11" class="text-center text-muted py-4">Sin datos.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>

{{-- Origen y servicio --}}
<div class="row g-4 mb-4">
    @foreach ([
        ['De dónde llegan', $origenes, 'origen', $maxOrigen],
        ['Servicios más pedidos', $servicios, 'servicio', $maxServicio],
    ] as [$titulo, $lista, $campo, $max])
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-body">
                    <div class="card-title-ik">{{ $titulo }}</div>
                    @forelse ($lista as $fila)
                        <div class="ik-dinero-fila" title="{{ $fila[$campo]->label() }}: {{ $fila['asignados'] }} prospecto(s), {{ $fila['ganados'] }} ganado(s), {{ $fila['perdidos'] }} perdido(s), valor ganado {{ soles($fila['valor_ganado']) }}">
                            <div class="d-flex justify-content-between gap-2 small mb-1">
                                <a href="{{ route('dashboard', array_diff_key($base, [$campo => 1]) + [$campo => $fila[$campo]->value]) }}" class="text-reset">
                                    {{ $fila[$campo]->label() }} · <span class="fw-semibold">{{ $fila['asignados'] }}</span>
                                </a>
                                <span class="text-muted text-nowrap">
                                    {{ $fila['ganados'] }} {{ $fila['ganados'] === 1 ? 'ganado' : 'ganados' }}
                                    · cierre {{ porcentaje($fila['tasa_cierre']) }}
                                </span>
                            </div>
                            <div class="ik-barra"><span style="width: {{ round(100 * $fila['asignados'] / $max) }}%"></span></div>
                        </div>
                    @empty
                        <div class="text-muted small">Sin datos con estos filtros.</div>
                    @endforelse
                </div>
            </div>
        </div>
    @endforeach
</div>

{{-- Evolución en el tiempo --}}
<div class="row g-4">
    <div class="col-lg-8">
        <div class="card h-100">
            <div class="card-body">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
                    <div class="card-title-ik mb-0">Nuevos y ganados por mes</div>
                    <div class="ik-leyenda">
                        <span><i style="background:#008573"></i>Registrados</span>
                        <span><i style="background:#a86a00"></i>Ganados</span>
                    </div>
                </div>
                <div class="ik-cols" role="img" aria-label="Prospectos registrados y ganados por mes; los datos están en la tabla de abajo">
                    @foreach ($evolucion as $m)
                        <div class="mes">
                            <div class="col col-nuevos" style="height: {{ round(100 * $m['nuevos'] / $maxMes) }}%"
                                 title="{{ $m['etiqueta'] }}: {{ $m['nuevos'] }} registrado(s)">@if ($m['nuevos'])<span class="num">{{ $m['nuevos'] }}</span>@endif</div>
                            <div class="col col-ganados" style="height: {{ round(100 * $m['ganados'] / $maxMes) }}%"
                                 title="{{ $m['etiqueta'] }}: {{ $m['ganados'] }} ganado(s)">@if ($m['ganados'])<span class="num">{{ $m['ganados'] }}</span>@endif</div>
                        </div>
                    @endforeach
                </div>
                <div class="ik-cols-etiquetas">
                    @foreach ($evolucion as $m)<span>{{ $m['corta'] }}</span>@endforeach
                </div>
                <details class="mt-3 small">
                    <summary class="text-muted">Ver como tabla</summary>
                    <table class="table table-sm mt-2">
                        <thead><tr><th>Mes</th><th class="text-end">Registrados</th><th class="text-end">Ganados</th></tr></thead>
                        <tbody>
                        @foreach ($evolucion as $m)
                            <tr><td>{{ $m['etiqueta'] }}</td><td class="text-end">{{ $m['nuevos'] }}</td><td class="text-end">{{ $m['ganados'] }}</td></tr>
                        @endforeach
                        </tbody>
                    </table>
                </details>
            </div>
        </div>
    </div>
    <div class="col-lg-4 d-flex flex-column gap-4">
        <div class="card ik-tiempo flex-fill">
            <div class="card-body">
                <div class="card-title-ik mb-1">Tiempo de primera respuesta</div>
                <div class="cifra">{{ $tiempos['respuesta'] === null ? '—' : str_replace('.0', '', (string) $tiempos['respuesta']).' '.($tiempos['respuesta'] == 1 ? 'día' : 'días') }}</div>
                <div class="text-muted small">Promedio desde el registro hasta el primer contacto del equipo ({{ $tiempos['respuesta_n'] }} {{ $tiempos['respuesta_n'] === 1 ? 'prospecto' : 'prospectos' }}).</div>
            </div>
        </div>
        <div class="card ik-tiempo flex-fill">
            <div class="card-body">
                <div class="card-title-ik mb-1">Tiempo de cierre</div>
                <div class="cifra">{{ $tiempos['cierre'] === null ? '—' : str_replace('.0', '', (string) $tiempos['cierre']).' '.($tiempos['cierre'] == 1 ? 'día' : 'días') }}</div>
                <div class="text-muted small">Promedio desde el registro hasta ganarlo ({{ $tiempos['cierre_n'] }} {{ $tiempos['cierre_n'] === 1 ? 'venta' : 'ventas' }}).</div>
            </div>
        </div>
    </div>
</div>
@endsection
