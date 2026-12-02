@extends('layouts.app')

@section('titulo', 'Nuevo prospecto')

@section('contenido')
<a href="{{ route('prospectos.index') }}" class="ik-back">&larr; Volver a prospectos</a>
<h1 class="ik-title mt-3 mb-4">Nuevo prospecto</h1>

<form method="POST" action="{{ route('prospectos.store') }}" class="card card-body" style="max-width: 900px" novalidate>
    @csrf
    @include('prospectos._campos', ['p' => null, 'conSeguimiento' => true])
    @unless ($puedeAsignar)
        <p class="small text-muted mt-3 mb-0">Usted quedará como responsable de este prospecto.</p>
    @endunless
    <div class="mt-4 d-flex gap-2">
        <button class="btn btn-primary">Registrar prospecto</button>
        <a href="{{ route('prospectos.index') }}" class="btn btn-outline-secondary">Cancelar</a>
    </div>
</form>
@endsection
