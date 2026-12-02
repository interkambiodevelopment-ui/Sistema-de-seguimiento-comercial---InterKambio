@extends('layouts.app')

@section('titulo', 'Prospectos')

@section('contenido')
<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h4 mb-0">Prospectos <span class="text-muted fs-6">({{ $prospectos->total() }})</span></h1>
    <a href="{{ route('prospectos.create') }}" class="btn btn-primary">+ Nuevo prospecto</a>
</div>

<form method="GET" action="{{ route('prospectos.index') }}" class="card card-body shadow-sm mb-3">
    <div class="row g-2 align-items-end">
        <div class="col-md-3">
            <label class="form-label small mb-1" for="q">Buscar</label>
            <input type="search" name="q" id="q" value="{{ $filtros['texto'] }}" class="form-control"
                   placeholder="Nombre, empresa, correo o teléfono">
        </div>
        <div class="col-md-2">
            <label class="form-label small mb-1" for="servicio">Servicio</label>
            <select name="servicio" id="servicio" class="form-select">
                <option value="">Todos</option>
                @foreach (App\Enums\Servicio::opciones() as $valor => $etiqueta)
                    <option value="{{ $valor }}" @selected($filtros['servicio'] === $valor)>{{ $etiqueta }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label small mb-1" for="estado">Estado</label>
            <select name="estado" id="estado" class="form-select">
                <option value="">Todos</option>
                @foreach (App\Enums\Estado::opciones() as $valor => $etiqueta)
                    <option value="{{ $valor }}" @selected($filtros['estado'] === $valor)>{{ $etiqueta }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label small mb-1" for="responsable">Responsable</label>
            <select name="responsable" id="responsable" class="form-select">
                <option value="">Todos</option>
                <option value="sin" @selected($filtros['responsable'] === 'sin')>Sin asignar</option>
                @foreach ($usuarios as $u)
                    <option value="{{ $u->id }}" @selected($filtros['responsable'] === (string) $u->id)>{{ $u->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-3 d-flex gap-2">
            <button class="btn btn-primary">Filtrar</button>
            <a href="{{ route('prospectos.index') }}" class="btn btn-outline-secondary">Limpiar</a>
            <a href="{{ route('prospectos.exportar', request()->query()) }}" class="btn btn-outline-success">Exportar CSV</a>
        </div>
    </div>
</form>

<div class="card shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover mb-0 tabla-compacta">
            <thead class="table-light">
            <tr>
                <th>#</th>
                <th>Prospecto</th>
                <th>Servicio</th>
                <th>Estado</th>
                <th class="text-end">Valor</th>
                <th>Próximo seguimiento</th>
                <th>Responsable</th>
                <th>Origen</th>
            </tr>
            </thead>
            <tbody>
            @forelse ($prospectos as $p)
                @php($vencido = $p->proximo_seguimiento && $p->proximo_seguimiento->lt(today()))
                <tr>
                    <td class="text-muted">{{ $p->id }}</td>
                    <td>
                        <a href="{{ route('prospectos.show', $p) }}" class="fw-semibold">{{ $p->nombre }}</a>
                        @if ($p->empresa)<div class="small text-muted">{{ $p->empresa }}</div>@endif
                    </td>
                    <td>{{ $p->servicio->label() }}</td>
                    <td>@include('partials.estado', ['estado' => $p->estado])</td>
                    <td class="text-end text-nowrap">{{ soles($p->valor_estimado) }}</td>
                    <td class="text-nowrap {{ $vencido ? 'text-danger fw-semibold' : '' }}">
                        {{ fecha_corta($p->proximo_seguimiento) }} @if ($vencido)<span class="small">(vencido)</span>@endif
                    </td>
                    <td>{{ $p->responsable?->name ?? 'Sin asignar' }}</td>
                    <td class="small">{{ $p->origen->label() }}</td>
                </tr>
            @empty
                <tr><td colspan="8" class="text-center text-muted py-4">No se encontraron prospectos con esos filtros.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="mt-3">{{ $prospectos->links() }}</div>
@endsection
