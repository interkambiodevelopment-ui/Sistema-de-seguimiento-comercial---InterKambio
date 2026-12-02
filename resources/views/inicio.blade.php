@extends('layouts.app')

@section('titulo', 'Recordatorios')

@section('contenido')
<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h4 mb-0">Recordatorios del día</h1>
    <span class="text-muted">{{ now()->translatedFormat('l j \d\e F \d\e Y') }}</span>
</div>

<div class="row g-3 mb-4">
    @foreach ([
        ['Vencidos', count($grupos['vencidos']), 'danger'],
        ['Para hoy', count($grupos['hoy']), 'warning'],
        ['Próximos '.$diasProximos.' días', count($grupos['proximos']), 'primary'],
        ['Oportunidades abiertas', $totalAbiertas, 'secondary'],
        ['Valor en curso', soles($valorEnCurso), 'success'],
    ] as [$etiqueta, $cifra, $color])
        <div class="col-6 col-md-4 col-xl">
            <div class="card shadow-sm tarjeta-cifra border-start border-4 border-{{ $color }} h-100">
                <div class="card-body">
                    <div class="text-muted small">{{ $etiqueta }}</div>
                    <div class="cifra text-{{ $color }}">{{ $cifra }}</div>
                </div>
            </div>
        </div>
    @endforeach
</div>

@include('partials.recordatorios', ['items' => $grupos['vencidos'], 'titulo' => 'Seguimientos vencidos', 'color' => 'danger',
    'vacio' => 'No hay seguimientos vencidos. ¡Bien!', 'mostrar' => 'retraso'])
@include('partials.recordatorios', ['items' => $grupos['hoy'], 'titulo' => 'Para hoy', 'color' => 'warning',
    'vacio' => 'No hay seguimientos para hoy.', 'mostrar' => 'hoy'])
@include('partials.recordatorios', ['items' => $grupos['proximos'], 'titulo' => 'Próximos '.$diasProximos.' días', 'color' => 'primary',
    'vacio' => 'No hay seguimientos en los próximos días.', 'mostrar' => 'faltan'])
@include('partials.recordatorios', ['items' => $grupos['estancados'], 'titulo' => 'Estancados (más de '.$diasEstancado.' días sin contacto)', 'color' => 'dark',
    'vacio' => 'No hay oportunidades estancadas.', 'mostrar' => 'sin_contacto'])
@include('partials.recordatorios', ['items' => $grupos['sin_seguimiento'], 'titulo' => 'Sin fecha de seguimiento', 'color' => 'secondary',
    'vacio' => 'Todas las oportunidades abiertas tienen fecha de seguimiento.', 'mostrar' => 'sin_contacto'])
@endsection
