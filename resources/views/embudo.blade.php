@extends('layouts.app')

@section('titulo', 'Embudo')

@php
    $maxCantidad = max(1, max(array_column($por_estado, 'cantidad')));
    $maxServicio = max(1, max($por_servicio));
@endphp

@section('contenido')
<h1 class="ik-title mb-4">Embudo comercial</h1>

<div class="row g-3">
    <div class="col-lg-7">
        <div class="card overflow-hidden h-100">
            <div class="card-header"><strong>Oportunidades por estado</strong></div>
            <div class="table-responsive">
                <table class="table mb-0 align-middle">
                    <thead><tr><th>Estado</th><th style="width:40%"></th><th class="text-end">Cantidad</th><th class="text-end">Valor estimado</th></tr></thead>
                    <tbody>
                    @foreach (App\Enums\Estado::cases() as $e)
                        @php($fila = $por_estado[$e->value])
                        <tr>
                            <td>@include('partials.estado', ['estado' => $e])</td>
                            <td>
                                <div class="ik-barra" role="img" aria-label="{{ $e->label() }}: {{ $fila['cantidad'] }}">
                                    <span style="width: {{ round(100 * $fila['cantidad'] / $maxCantidad) }}%; @if ($e === App\Enums\Estado::Perdido) background: var(--ik-red); @endif"></span>
                                </div>
                            </td>
                            <td class="text-end">{{ $fila['cantidad'] }}</td>
                            <td class="text-end text-nowrap">{{ soles($fila['valor']) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card ik-hero mb-3">
            <div class="card-body">
                <div class="ik-hero-label">Tasa de cierre · ganados / (ganados + perdidos)</div>
                <div class="ik-hero-monto my-1">{{ porcentaje($tasa_cierre) }}</div>
                <div class="ik-hero-pie">
                    {{ $por_estado['ganado']['cantidad'] }} ganada(s) · {{ $por_estado['perdido']['cantidad'] }} perdida(s)
                </div>
            </div>
        </div>
        <div class="card overflow-hidden">
            <div class="card-header"><strong>Prospectos por servicio</strong></div>
            <ul class="list-group list-group-flush">
                @foreach (App\Enums\Servicio::cases() as $s)
                    <li class="list-group-item px-4">
                        <div class="d-flex justify-content-between small mb-1">
                            <a href="{{ route('prospectos.index', ['servicio' => $s->value]) }}">{{ $s->label() }}</a>
                            <strong>{{ $por_servicio[$s->value] }}</strong>
                        </div>
                        <div class="ik-barra"><span style="width: {{ round(100 * $por_servicio[$s->value] / $maxServicio) }}%"></span></div>
                    </li>
                @endforeach
            </ul>
        </div>
    </div>
</div>
@endsection
