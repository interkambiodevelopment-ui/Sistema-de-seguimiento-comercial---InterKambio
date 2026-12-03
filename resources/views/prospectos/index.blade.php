@extends('layouts.app')

@use('App\Services\SeguimientoService')

@section('titulo', 'Prospectos')

@php
    $consulta = array_filter(request()->only(['q', 'servicio', 'estado', 'responsable', 'origen', 'desde', 'hasta', 'grupo']), fn ($v) => $v !== null && $v !== '');
    $sinGrupo = array_diff_key($consulta, ['grupo' => 1]);
    $hayFiltros = (bool) $consulta;
    $hoy = today();
@endphp

@section('contenido')
<div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-4">
    <div>
        <h1 class="ik-title">Prospectos</h1>
        <div class="ik-subtitle mt-1">
            {{ $prospectos->total() }} {{ $prospectos->total() === 1 ? 'resultado' : 'resultados' }}
            @if ($filtros['grupo']) · {{ SeguimientoService::GRUPOS[$filtros['grupo']] }}@endif
        </div>
    </div>
    <a href="{{ route('prospectos.exportar', request()->query()) }}" class="btn btn-claro">Exportar CSV</a>
</div>

{{-- Grupos rápidos (los mismos del Dashboard) --}}
<div class="d-flex flex-wrap gap-2 mb-3" role="group" aria-label="Grupos de prospectos">
    <a href="{{ route('prospectos.index', $sinGrupo) }}"
       class="btn btn-sm {{ $filtros['grupo'] === '' ? 'btn-primary' : 'btn-claro' }}">Todos</a>
    @foreach (SeguimientoService::GRUPOS as $clave => $nombre)
        <a href="{{ route('prospectos.index', $sinGrupo + ['grupo' => $clave]) }}"
           class="btn btn-sm {{ $filtros['grupo'] === $clave ? 'btn-primary' : 'btn-claro' }}"
           title="{{ SeguimientoService::DESCRIPCION_GRUPOS[$clave] }}">{{ $nombre }}</a>
    @endforeach
</div>

<form method="GET" action="{{ route('prospectos.index') }}" class="card card-body mb-3">
    @if ($filtros['grupo'])<input type="hidden" name="grupo" value="{{ $filtros['grupo'] }}">@endif
    <div class="row g-2 align-items-end">
        <div class="col-md-4">
            <label class="form-label" for="q">Buscar</label>
            <input type="search" name="q" id="q" value="{{ $filtros['texto'] }}" class="form-control"
                   placeholder="Nombre, empresa, correo o teléfono">
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label" for="estado">Estado</label>
            <select name="estado" id="estado" class="form-select">
                <option value="">Todos</option>
                @foreach (App\Enums\Estado::opciones() as $valor => $etiqueta)
                    <option value="{{ $valor }}" @selected($filtros['estado'] === $valor)>{{ $etiqueta }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-6 col-md-3">
            <label class="form-label" for="servicio">Servicio</label>
            <select name="servicio" id="servicio" class="form-select">
                <option value="">Todos</option>
                @foreach (App\Enums\Servicio::opciones() as $valor => $etiqueta)
                    <option value="{{ $valor }}" @selected($filtros['servicio'] === $valor)>{{ $etiqueta }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-6 col-md-3">
            <label class="form-label" for="responsable">Responsable</label>
            <select name="responsable" id="responsable" class="form-select">
                <option value="">Todos</option>
                <option value="sin" @selected($filtros['responsable'] === 'sin')>Sin asignar</option>
                @foreach ($usuarios as $u)
                    <option value="{{ $u->id }}" @selected($filtros['responsable'] === (string) $u->id)>{{ $u->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-6 col-md-3">
            <label class="form-label" for="origen">Origen</label>
            <select name="origen" id="origen" class="form-select">
                <option value="">Todos</option>
                @foreach (App\Enums\Origen::opciones() as $valor => $etiqueta)
                    <option value="{{ $valor }}" @selected($filtros['origen'] === $valor)>{{ $etiqueta }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label" for="desde">Registrados desde</label>
            <input type="date" id="desde" name="desde" value="{{ $filtros['desde'] }}" class="form-control">
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label" for="hasta">Hasta</label>
            <input type="date" id="hasta" name="hasta" value="{{ $filtros['hasta'] }}" class="form-control">
        </div>
        <div class="col-md-5 d-flex gap-2 justify-content-md-end">
            <button class="btn btn-primary">Filtrar</button>
            @if ($hayFiltros)<a href="{{ route('prospectos.index') }}" class="btn btn-claro">Limpiar</a>@endif
        </div>
    </div>
</form>

<div class="card overflow-hidden">
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
            <tr>
                <th>#</th>
                <th>Prospecto</th>
                <th>Servicio</th>
                <th>Estado</th>
                <th class="text-end">Contactos</th>
                <th>Último contacto</th>
                <th>Próximo seguimiento</th>
                <th>Responsable</th>
                <th class="text-end">Valor</th>
            </tr>
            </thead>
            <tbody>
            @forelse ($prospectos as $p)
                @php
                    $vencido = $p->estado->esAbierto() && $p->proximo_seguimiento && $p->proximo_seguimiento->lt($hoy);
                    $ultimo = $p->ultimo_contacto_equipo ? \Carbon\CarbonImmutable::parse($p->ultimo_contacto_equipo)->startOfDay() : null;
                @endphp
                <tr>
                    <td class="text-muted">{{ $p->id }}</td>
                    <td>
                        <div class="d-flex align-items-center gap-2">
                            <span class="ik-avatar ik-avatar-sm d-none d-md-inline-flex">{{ iniciales($p->nombre) }}</span>
                            <div>
                                <a href="{{ route('prospectos.show', $p) }}" class="fw-semibold text-reset">{{ $p->nombre }}</a>
                                @if ($p->empresa)<div class="small text-muted">{{ $p->empresa }}</div>@endif
                            </div>
                        </div>
                    </td>
                    <td class="small">{{ $p->servicio->label() }}<div class="text-muted">{{ $p->origen->label() }}</div></td>
                    <td>@include('partials.estado', ['estado' => $p->estado])</td>
                    <td class="text-end">{{ $p->contactos_equipo }}</td>
                    <td class="text-nowrap small">
                        @if ($ultimo) {{ fecha_corta($ultimo) }} <span class="text-muted">· {{ hace_texto((int) $ultimo->diffInDays($hoy)) }}</span>
                        @else <span class="text-muted">Nunca</span> @endif
                    </td>
                    <td class="text-nowrap small">
                        {{ seguimiento_texto($p->proximo_seguimiento, $p->hora_seguimiento) }}
                        @if ($vencido)<span class="ik-pill ik-pill-danger ms-1">vencido</span>@endif
                    </td>
                    <td class="small">{{ $p->responsable?->name ?? 'Sin asignar' }}</td>
                    <td class="text-end text-nowrap">{{ soles($p->valor_estimado) }}</td>
                </tr>
            @empty
                <tr><td colspan="9" class="text-center text-muted py-4">No se encontraron prospectos con esos filtros.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="mt-3">{{ $prospectos->links() }}</div>
@endsection
