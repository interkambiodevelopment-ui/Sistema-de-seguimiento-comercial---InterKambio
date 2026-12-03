@extends('layouts.app')

@section('titulo', 'Editar prospecto')

@section('contenido')
<a href="{{ route('prospectos.show', $prospecto) }}" class="ik-back">&larr; Volver a la ficha</a>
<h1 class="ik-title mt-3 mb-4">Editar · {{ $prospecto->nombre }}</h1>

<form method="POST" action="{{ route('prospectos.update', $prospecto) }}" class="card card-body" style="max-width: 900px" novalidate>
    @csrf
    @method('PUT')
    @include('prospectos._campos', ['p' => $prospecto, 'conSeguimiento' => false])
    <p class="small text-muted mt-3 mb-0">El estado y la fecha de seguimiento se cambian desde la ficha (registrar contacto, reprogramar, etc.).</p>
    @if ($prospecto->estado->esCerrado())
        @can('asignar', App\Models\Prospecto::class)
            <p class="small text-muted mt-1 mb-0">Responsable: {{ $prospecto->responsable?->name ?? 'Sin asignar' }}. No se puede cambiar porque la venta ya finalizó ({{ $prospecto->estado->label() }}).</p>
        @endcan
    @endif
    <div class="mt-4 d-flex gap-2">
        <button class="btn btn-primary">Guardar cambios</button>
        <a href="{{ route('prospectos.show', $prospecto) }}" class="btn btn-outline-secondary">Cancelar</a>
    </div>
</form>

@can('delete', $prospecto)
    <div class="card mt-4 border-danger-subtle" style="max-width: 900px">
        <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div>
                <div class="fw-bold text-danger">Zona de peligro</div>
                <div class="small text-muted">Eliminar el prospecto borra también sus contactos y su historial. No se puede deshacer.</div>
            </div>
            <form method="POST" action="{{ route('prospectos.destroy', $prospecto) }}"
                  onsubmit="return confirm('¿Eliminar este prospecto con todo su historial? Esta acción no se puede deshacer.')">
                @csrf @method('DELETE')
                <button class="btn btn-outline-danger">Eliminar</button>
            </form>
        </div>
    </div>
@endcan
@endsection
