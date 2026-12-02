@extends('layouts.app')

@section('titulo', 'Editar prospecto')

@section('contenido')
<h1 class="h4 mb-3">Editar prospecto #{{ $prospecto->id }}</h1>

<form method="POST" action="{{ route('prospectos.update', $prospecto) }}" class="card card-body shadow-sm" novalidate>
    @csrf
    @method('PUT')
    @include('prospectos._campos', ['p' => $prospecto, 'conSeguimiento' => false])
    <p class="small text-muted mt-3 mb-0">El estado y la fecha de seguimiento se cambian desde la ficha (registrar contacto, reprogramar, etc.).</p>
    <div class="mt-4 d-flex gap-2">
        <button class="btn btn-primary">Guardar cambios</button>
        <a href="{{ route('prospectos.show', $prospecto) }}" class="btn btn-outline-secondary">Cancelar</a>
    </div>
</form>
@endsection
