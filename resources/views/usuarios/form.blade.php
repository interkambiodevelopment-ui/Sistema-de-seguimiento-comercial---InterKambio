@extends('layouts.app')

@php($editando = $usuario->exists)

@section('titulo', $editando ? 'Editar usuario' : 'Nuevo usuario')

@section('contenido')
<a href="{{ route('usuarios.index') }}" class="ik-back">&larr; Volver a usuarios</a>
<h1 class="ik-title mt-3 mb-4">{{ $editando ? 'Editar usuario' : 'Nuevo usuario' }}</h1>

<form method="POST" action="{{ $editando ? route('usuarios.update', $usuario) : route('usuarios.store') }}"
      class="card card-body" style="max-width: 640px" novalidate>
    @csrf
    @if ($editando) @method('PUT') @endif

    <div class="mb-3">
        <label for="name" class="form-label">Nombre</label>
        <input type="text" id="name" name="name" value="{{ old('name', $usuario->name) }}" required maxlength="255"
               class="form-control @error('name') is-invalid @enderror">
        @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="mb-3">
        <label for="email" class="form-label">Correo (usuario para entrar)</label>
        <input type="email" id="email" name="email" value="{{ old('email', $usuario->email) }}" required maxlength="255"
               class="form-control @error('email') is-invalid @enderror">
        @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="mb-3">
        <label for="rol" class="form-label">Rol</label>
        <select id="rol" name="rol" class="form-select @error('rol') is-invalid @enderror">
            @foreach (App\Enums\Rol::opciones() as $valor => $etiqueta)
                <option value="{{ $valor }}" @selected(old('rol', $usuario->rol?->value ?? 'vendedor') === $valor)>{{ $etiqueta }}</option>
            @endforeach
        </select>
        @error('rol') <div class="invalid-feedback">{{ $message }}</div> @enderror
        <div class="form-text">Administrador: ve todo y gestiona usuarios. Vendedor: ve y edita sus prospectos y los no asignados.</div>
    </div>
    <div class="row g-3 mb-3">
        <div class="col-sm-6">
            <label for="password" class="form-label">Contraseña @if ($editando)<span class="text-muted small">(dejar vacío para no cambiarla)</span>@endif</label>
            <input type="password" id="password" name="password" autocomplete="new-password"
                   class="form-control @error('password') is-invalid @enderror">
            @error('password') <div class="invalid-feedback">{{ $message }}</div> @enderror
            <div class="form-text">Mínimo 8 caracteres.</div>
        </div>
        <div class="col-sm-6">
            <label for="password_confirmation" class="form-label">Repetir contraseña</label>
            <input type="password" id="password_confirmation" name="password_confirmation" autocomplete="new-password" class="form-control">
        </div>
    </div>
    <div class="d-flex gap-2">
        <button class="btn btn-primary">{{ $editando ? 'Guardar cambios' : 'Crear usuario' }}</button>
        <a href="{{ route('usuarios.index') }}" class="btn btn-outline-secondary">Cancelar</a>
    </div>
</form>
@endsection
