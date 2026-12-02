@extends('layouts.app')

@section('titulo', 'Embudo')

@php
    $maxCantidad = max(1, max(array_column($por_estado, 'cantidad')));
    $maxServicio = max(1, max($por_servicio));
@endphp

@section('contenido')
<h1 class="h4 mb-3">Embudo comercial</h1>

<div class="row g-3">
    <div class="col-lg-7">
        <div class="card shadow-sm h-100">
            <div class="card-header"><strong>Oportunidades por estado</strong></div>
            <div class="table-responsive">
                <table class="table mb-0 align-middle">
                    <thead class="table-light"><tr><th>Estado</th><th style="width:40%"></th><th class="text-end">Cantidad</th><th class="text-end">Valor estimado</th></tr></thead>
                    <tbody>
                    @foreach (App\Enums\Estado::cases() as $e)
                        @php($fila = $por_estado[$e->value])
                        <tr>
                            <td>@include('partials.estado', ['estado' => $e])</td>
                            <td>
                                <div class="progress" role="progressbar" aria-label="{{ $e->label() }}" aria-valuenow="{{ $fila['cantidad'] }}" aria-valuemin="0" aria-valuemax="{{ $maxCantidad }}">
                                    <div class="progress-bar bg-{{ $e->color() }}" style="width: {{ round(100 * $fila['cantidad'] / $maxCantidad) }}%"></div>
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
        <div class="card shadow-sm mb-3">
            <div class="card-body text-center">
                <div class="text-muted small">Tasa de cierre (ganados / (ganados + perdidos))</div>
                <div class="display-6 fw-bold text-success">{{ $tasa_cierre === null ? '—' : number_format($tasa_cierre, 1).' %' }}</div>
                <div class="small text-muted">
                    {{ $por_estado['ganado']['cantidad'] }} ganada(s) · {{ $por_estado['perdido']['cantidad'] }} perdida(s)
                </div>
            </div>
        </div>
        <div class="card shadow-sm">
            <div class="card-header"><strong>Prospectos por servicio</strong></div>
            <ul class="list-group list-group-flush">
                @foreach (App\Enums\Servicio::cases() as $s)
                    <li class="list-group-item">
                        <div class="d-flex justify-content-between small mb-1">
                            <a href="{{ route('prospectos.index', ['servicio' => $s->value]) }}">{{ $s->label() }}</a>
                            <strong>{{ $por_servicio[$s->value] }}</strong>
                        </div>
                        <div class="progress" style="height:6px" role="progressbar" aria-label="{{ $s->label() }}" aria-valuenow="{{ $por_servicio[$s->value] }}" aria-valuemin="0" aria-valuemax="{{ $maxServicio }}">
                            <div class="progress-bar" style="width: {{ round(100 * $por_servicio[$s->value] / $maxServicio) }}%"></div>
                        </div>
                    </li>
                @endforeach
            </ul>
        </div>
    </div>
</div>
@endsection
