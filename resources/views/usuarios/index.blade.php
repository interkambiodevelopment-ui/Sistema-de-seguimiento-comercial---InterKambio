@extends('layouts.app')

@section('titulo', 'Usuarios')

@section('contenido')
<div class="d-flex justify-content-between align-items-center mb-4">
    <h1 class="ik-title">Usuarios</h1>
    <a href="{{ route('usuarios.create') }}" class="btn btn-primary">+ Nuevo usuario</a>
</div>

<div class="card overflow-hidden">
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead><tr><th>Nombre</th><th>Correo</th><th>Rol</th><th class="text-end">Prospectos a cargo</th><th></th></tr></thead>
            <tbody>
            @foreach ($usuarios as $u)
                <tr>
                    <td><div class="d-flex align-items-center gap-2"><span class="ik-avatar ik-avatar-sm">{{ iniciales($u->name) }}</span><span class="fw-semibold">{{ $u->name }}</span> @if ($u->is(auth()->user()))<span class="ik-pill">usted</span>@endif</div></td>
                    <td>{{ $u->email }}</td>
                    <td><span class="ik-pill {{ $u->esAdmin() ? 'ik-pill-teal' : '' }}">{{ $u->rol->label() }}</span></td>
                    <td class="text-end">
                        <a href="{{ route('prospectos.index', ['responsable' => $u->id]) }}">{{ $u->prospectos_count }}</a>
                    </td>
                    <td class="text-end text-nowrap">
                        <a href="{{ route('usuarios.edit', $u) }}" class="btn btn-sm btn-claro">Editar</a>
                        @can('delete', $u)
                            <form method="POST" action="{{ route('usuarios.destroy', $u) }}" class="d-inline"
                                  onsubmit="return confirm(@js('¿Eliminar a '.$u->name.'? Sus prospectos quedarán sin responsable.'))">
                                @csrf @method('DELETE')
                                <button class="btn btn-sm btn-outline-danger">Eliminar</button>
                            </form>
                        @endcan
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection
