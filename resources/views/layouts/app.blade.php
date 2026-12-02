<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('titulo', 'Inicio') · Interkambio Seguimiento</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"
          integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <style>
        body { background: #f4f6f9; }
        .navbar-brand b { color: #fff; }
        .tarjeta-cifra .cifra { font-size: 1.9rem; font-weight: 700; line-height: 1.1; }
        .table td, .table th { vertical-align: middle; }
        .tabla-compacta { font-size: .92rem; }
        .text-pre { white-space: pre-line; }
    </style>
</head>
<body>
@auth
<nav class="navbar navbar-expand-lg navbar-dark" style="background:#12355b">
    <div class="container-xl">
        <a class="navbar-brand" href="{{ route('inicio') }}"><b>Interkambio</b> · Seguimiento</a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#menu"
                aria-controls="menu" aria-expanded="false" aria-label="Abrir menú">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="menu">
            <ul class="navbar-nav me-auto">
                <li class="nav-item"><a class="nav-link @if(request()->routeIs('inicio')) active @endif" href="{{ route('inicio') }}">Recordatorios</a></li>
                <li class="nav-item"><a class="nav-link @if(request()->routeIs('prospectos.index', 'prospectos.show', 'prospectos.edit')) active @endif" href="{{ route('prospectos.index') }}">Prospectos</a></li>
                <li class="nav-item"><a class="nav-link @if(request()->routeIs('embudo')) active @endif" href="{{ route('embudo') }}">Embudo</a></li>
                @can('viewAny', App\Models\User::class)
                    <li class="nav-item"><a class="nav-link @if(request()->routeIs('usuarios.*')) active @endif" href="{{ route('usuarios.index') }}">Usuarios</a></li>
                @endcan
            </ul>
            <a href="{{ route('prospectos.create') }}" class="btn btn-warning btn-sm me-3">+ Nuevo prospecto</a>
            <span class="navbar-text text-white-50 me-2 small">{{ auth()->user()->name }} ({{ auth()->user()->rol->label() }})</span>
            <form method="POST" action="{{ route('logout') }}" class="d-inline">
                @csrf
                <button class="btn btn-outline-light btn-sm">Salir</button>
            </form>
        </div>
    </div>
</nav>
@endauth

<main class="container-xl py-4">
    @if (session('ok'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            {{ session('ok') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
        </div>
    @endif
    @if (session('error'))
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            {{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
        </div>
    @endif

    @yield('contenido')
</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"
        integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
</body>
</html>
