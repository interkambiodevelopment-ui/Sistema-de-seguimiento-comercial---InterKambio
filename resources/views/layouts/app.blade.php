<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('titulo', 'Hoy') · Interkambio Seguimiento</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Figtree:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"
          integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <link href="{{ asset('css/interkambio.css') }}?v={{ filemtime(public_path('css/interkambio.css')) }}" rel="stylesheet">
</head>
<body>
@auth
@php($yo = auth()->user())
<nav class="navbar navbar-expand-lg ik-nav py-2">
    <div class="container-xl">
        <a class="navbar-brand" href="{{ route('inicio') }}"><span class="ik-brand-mark">i</span>Interkambio</a>
        <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#menu"
                aria-controls="menu" aria-expanded="false" aria-label="Abrir menú">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="menu">
            <ul class="navbar-nav me-auto ms-lg-4 my-2 my-lg-0">
                <li class="nav-item"><a class="nav-link @if(request()->routeIs('inicio')) active @endif" href="{{ route('inicio') }}">Hoy</a></li>
                <li class="nav-item"><a class="nav-link @if(request()->routeIs('prospectos.index', 'prospectos.show', 'prospectos.edit')) active @endif" href="{{ route('prospectos.index') }}">Prospectos</a></li>
                <li class="nav-item"><a class="nav-link @if(request()->routeIs('embudo')) active @endif" href="{{ route('embudo') }}">Embudo</a></li>
                <li class="nav-item"><a class="nav-link @if(request()->routeIs('dashboard')) active @endif" href="{{ route('dashboard') }}">Dashboard</a></li>
                @can('viewAny', App\Models\User::class)
                    <li class="nav-item"><a class="nav-link @if(request()->routeIs('usuarios.*')) active @endif" href="{{ route('usuarios.index') }}">Usuarios</a></li>
                @endcan
            </ul>
            <div class="d-flex align-items-center gap-2">
                <a href="{{ route('prospectos.create') }}" class="btn btn-dark">+ Nuevo prospecto</a>
                <div class="dropdown">
                    <button class="btn p-0 border-0 dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false"
                            aria-label="Menú de {{ $yo->name }}">
                        <span class="ik-avatar ik-avatar-sm">{{ iniciales($yo->name) }}</span>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end shadow-sm" style="border-radius:.8rem">
                        <li class="px-3 py-2">
                            <div class="fw-semibold">{{ $yo->name }}</div>
                            <div class="small text-muted">{{ $yo->email }} · {{ $yo->rol->label() }}</div>
                        </li>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button class="dropdown-item">Cerrar sesión</button>
                            </form>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</nav>
@endauth

<main class="@auth container-xl py-4 py-lg-5 @endauth">
    @auth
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
    @endauth

    @yield('contenido')
</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"
        integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
@stack('scripts')
</body>
</html>
