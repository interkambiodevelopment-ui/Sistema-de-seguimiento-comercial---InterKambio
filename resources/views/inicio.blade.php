@extends('layouts.app')

@section('titulo', 'Hoy')

@php
    $nV = count($grupos['vencidos']);
    $nH = count($grupos['hoy']);
    $nP = count($grupos['proximos']);
    $nAtender = $nV + $nH;
    $partes = [];
    if ($nV) { $partes[] = $nV.' '.($nV === 1 ? 'vencido' : 'vencidos'); }
    if ($nH) { $partes[] = $nH.' para hoy'; }
    $subtitulo = $partes ? implode(' y ', $partes).'.' : '';
    if ($nP) {
        $subtitulo .= ($nAtender ? ' Después vienen ' : ' Vienen ').$nP.($nAtender ? ' más' : '').' en los próximos '.$diasProximos.' días.';
    } elseif (! $nAtender) {
        $subtitulo = 'Tampoco hay seguimientos en los próximos '.$diasProximos.' días.';
    }
    $atender = array_merge($grupos['vencidos'], $grupos['hoy']);
    $yo = auth()->user();
    $abiertosEmbudo = collect(App\Enums\Estado::abiertos())->map(fn ($e) => [$e, $embudo['por_estado'][$e->value]]);
    $maxValor = max(1, $abiertosEmbudo->max(fn ($x) => $x[1]['valor']));
    $ganadas = $embudo['por_estado']['ganado']['cantidad'];
    $perdidas = $embudo['por_estado']['perdido']['cantidad'];
@endphp

@section('contenido')
<div class="row g-4 g-xl-5">
    <div class="col-lg-8">
        <div class="ik-kicker mb-2">{{ Str::ucfirst($hoy->translatedFormat('l j \d\e F')) }}</div>
        <h1 class="ik-title">
            @if ($nAtender)
                Tienes {{ $nAtender }} {{ $nAtender === 1 ? 'seguimiento' : 'seguimientos' }} por atender
            @else
                No tienes seguimientos pendientes para hoy
            @endif
        </h1>
        @if ($subtitulo)
            <p class="ik-subtitle mt-2 mb-0">{{ $subtitulo }}</p>
        @endif

        @if ($atender)
            <div class="ik-section-label">Atender ahora</div>
            @foreach ($atender as $r)
                @php($p = $r->prospecto)
                <div class="card ik-seg">
                    <div class="d-md-flex gap-3 align-items-start">
                        <div class="d-flex gap-3 flex-grow-1 min-w-0">
                            <span class="ik-avatar">{{ iniciales($p->nombre) }}</span>
                            <div class="min-w-0">
                                <div class="d-flex flex-wrap align-items-center gap-2">
                                    <a href="{{ route('prospectos.show', $p) }}" class="ik-seg-nombre">{{ $p->nombre }}</a>
                                    @if ($r->diasRetraso > 0)
                                        <span class="ik-pill ik-pill-danger">Vencido hace {{ dias_texto($r->diasRetraso) }}</span>
                                    @else
                                        <span class="ik-pill ik-pill-warning">Para hoy{{ $p->hora_seguimiento ? ' · '.hora_corta($p->hora_seguimiento) : '' }}</span>
                                    @endif
                                </div>
                                <div class="ik-seg-linea mt-1">{{ $p->empresa ? $p->empresa.' · ' : '' }}{{ $p->servicio->label() }}</div>
                                <div class="ik-seg-detalle mt-2">
                                    @include('partials.estado', ['estado' => $p->estado])
                                    @if ($r->nuncaContactado())
                                        Aún sin contactar: registrada {{ hace_texto($r->diasSinContacto) }}.
                                    @else
                                        Último contacto {{ hace_texto($r->diasSinContacto) }}: {{ frase_resumen($r->ultimoResumen) }}
                                    @endif
                                </div>
                            </div>
                        </div>
                        <div class="ik-seg-acciones">
                            @if ($wa = $p->whatsappUrl($yo))
                                <a href="{{ $wa }}" target="_blank" rel="noopener" class="btn btn-outline-primary btn-sm">Escribir por WhatsApp</a>
                            @endif
                            <a href="{{ route('prospectos.show', $p) }}#registrar-contacto" class="btn btn-primary btn-sm">Registrar contacto</a>
                        </div>
                    </div>
                </div>
            @endforeach
        @endif

        @if ($grupos['proximos'])
            <div class="ik-section-label">Próximos {{ $diasProximos }} días</div>
            @foreach ($grupos['proximos'] as $r)
                @php($p = $r->prospecto)
                <a href="{{ route('prospectos.show', $p) }}" class="card ik-fila text-reset text-decoration-none">
                    <div class="d-flex align-items-center gap-3">
                        <div class="ik-fecha-caja">
                            <div class="dia-semana">{{ mb_strtoupper(rtrim($p->proximo_seguimiento->translatedFormat('D'), '.')) }}</div>
                            <div class="dia">{{ $p->proximo_seguimiento->day }}</div>
                        </div>
                        <div class="flex-grow-1 min-w-0">
                            <div class="fw-bold">{{ $p->nombre }}</div>
                            <div class="ik-seg-detalle">{{ $p->empresa ? $p->empresa.' · ' : '' }}{{ $p->servicio->label() }}@if ($p->hora_seguimiento) · <span class="fw-semibold text-teal">{{ hora_corta($p->hora_seguimiento) }}</span>@endif</div>
                        </div>
                        <div class="text-end d-none d-sm-block">
                            @include('partials.estado', ['estado' => $p->estado])
                        </div>
                        <div class="fw-bold text-end" style="min-width:90px">{{ soles($p->valor_estimado) }}</div>
                    </div>
                </a>
            @endforeach
        @endif

        @foreach ([
            ['estancados', 'Estancados · más de '.$diasEstancado.' días sin contacto'],
            ['sin_seguimiento', 'Sin fecha de seguimiento'],
        ] as [$clave, $titulo])
            @if ($grupos[$clave])
                <div class="ik-section-label">{{ $titulo }}</div>
                @foreach ($grupos[$clave] as $r)
                    @php($p = $r->prospecto)
                    <a href="{{ route('prospectos.show', $p) }}" class="card ik-fila text-reset text-decoration-none">
                        <div class="d-flex align-items-center gap-3">
                            <span class="ik-avatar ik-avatar-sm">{{ iniciales($p->nombre) }}</span>
                            <div class="flex-grow-1 min-w-0">
                                <div class="fw-bold">{{ $p->nombre }}</div>
                                <div class="ik-seg-detalle">{{ $p->empresa ? $p->empresa.' · ' : '' }}{{ $p->servicio->label() }}</div>
                            </div>
                            <div class="text-end d-none d-sm-block">
                                @include('partials.estado', ['estado' => $p->estado])
                                <div class="ik-seg-detalle mt-1">{{ dias_texto($r->diasSinContacto) }} sin contacto</div>
                            </div>
                            <div class="fw-bold text-end" style="min-width:90px">{{ soles($p->valor_estimado) }}</div>
                        </div>
                    </a>
                @endforeach
            @endif
        @endforeach
    </div>

    <div class="col-lg-4">
        <div class="card ik-hero mb-3">
            <div class="card-body">
                <div class="ik-hero-label">Valor en curso</div>
                <div class="ik-hero-monto my-1">{{ soles($valorEnCurso) }}</div>
                <div class="ik-hero-pie">en {{ $totalAbiertas }} {{ $totalAbiertas === 1 ? 'oportunidad abierta' : 'oportunidades abiertas' }}</div>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-body">
                <div class="card-title-ik">Dónde está el dinero</div>
                @foreach ($abiertosEmbudo as [$estado, $dato])
                    <div class="ik-dinero-fila">
                        <div class="d-flex justify-content-between small mb-1">
                            <span>{{ $estado->label() }} · {{ $dato['cantidad'] }}</span>
                            <span class="fw-semibold">{{ soles($dato['valor']) }}</span>
                        </div>
                        <div class="ik-barra"><span style="width: {{ round(100 * $dato['valor'] / $maxValor) }}%"></span></div>
                    </div>
                @endforeach
            </div>
        </div>

        <div class="card">
            <div class="card-body">
                <div class="card-title-ik mb-1">Cierres</div>
                <div class="d-flex align-items-baseline gap-2">
                    <span class="fw-800" style="font-size:2.2rem">{{ porcentaje($embudo['tasa_cierre']) }}</span>
                    <span class="text-muted small">tasa de cierre</span>
                </div>
                <div class="text-muted small">
                    {{ $ganadas }} {{ $ganadas === 1 ? 'ganada' : 'ganadas' }} · {{ $perdidas }} {{ $perdidas === 1 ? 'perdida' : 'perdidas' }}
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
