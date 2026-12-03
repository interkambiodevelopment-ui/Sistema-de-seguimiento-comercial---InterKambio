@extends('layouts.app')

@use('App\Enums\Estado')
@use('App\Enums\Medio')

@php
    /** @var \App\Models\Prospecto $p */
    $p = $prospecto;
    // Valor anterior de un campo solo si el envío fallido fue de ese formulario
    $old = fn (string $form, string $campo, $defecto = '') => old('_form') === $form ? old($campo, $defecto) : $defecto;

    $clasePill = match (true) {
        str_contains($situacion, 'VENCIDO') => 'ik-pill-danger',
        str_contains($situacion, 'HOY') => 'ik-pill-warning',
        str_starts_with($situacion, 'Próximo') => 'ik-pill-teal',
        $p->estado === Estado::Ganado => 'ik-pill-success',
        $p->estado === Estado::Perdido => 'ik-pill-danger',
        default => 'ik-pill-dark',
    };

    // Pasos del embudo. Si se perdió, se marcan como hechos los pasos alcanzados antes de perderse.
    $pasos = [Estado::Nuevo, Estado::Contactado, Estado::CotizacionEnviada, Estado::Negociacion, Estado::Ganado];
    $alcanzado = $p->estado;
    if ($p->estado === Estado::Perdido) {
        $alcanzado = $historial->first(fn ($h) => $h->estado_nuevo === Estado::Perdido && ! $h->esCambioDeResponsable())?->estado_anterior ?? Estado::Nuevo;
    }
    $indiceActual = array_search($alcanzado, $pasos, true);

    // Historial unificado: contactos y cambios de estado, del más reciente al más antiguo
    // (a igual fecha, los contactos van encima de los cambios de estado).
    $estadoEn = function ($fecha) use ($historial) {
        return $historial->filter(fn ($h) => $h->fecha->lte($fecha))
            ->sortByDesc(fn ($h) => $h->fecha->format('Ymd').str_pad($h->id, 10, '0', STR_PAD_LEFT))
            ->first()?->estado_nuevo;
    };
    $eventos = collect();
    foreach ($contactos as $c) {
        $eventos->push(['tipo' => 'contacto', 'fecha' => $c->fecha, 'orden' => 1, 'id' => $c->id, 'item' => $c, 'estado' => $estadoEn($c->fecha)]);
    }
    foreach ($historial as $h) {
        $eventos->push(['tipo' => 'estado', 'fecha' => $h->fecha, 'orden' => 0, 'id' => $h->id, 'item' => $h]);
    }
    $eventos = $eventos->sortByDesc(fn ($e) => $e['fecha']->format('Ymd').$e['orden'].str_pad($e['id'], 10, '0', STR_PAD_LEFT))->values();
    $tituloContacto = fn (Medio $m) => match ($m) {
        Medio::Reunion => 'Reunión',
        Medio::Videollamada => 'Videollamada',
        Medio::FormularioWeb => 'Mensaje del cliente',
        default => 'Contacto por '.($m === Medio::Whatsapp ? 'WhatsApp' : mb_strtolower($m->label())),
    };

    $sufijoSituacion = match (true) {
        $p->estado->esAbierto() && (bool) $p->hora_seguimiento => ' a las '.hora_corta($p->hora_seguimiento),
        $p->estado === Estado::Perdido && (bool) $p->motivo_perdida => ': '.$p->motivo_perdida,
        default => '',
    };
    $estadoContacto = $old('contacto', 'nuevo_estado', $p->estado === Estado::Nuevo ? Estado::Contactado->value : $p->estado->value);
    $puedeEditar = auth()->user()->can('update', $p);
@endphp

@section('titulo', $p->nombre)

@section('contenido')
<a href="{{ route('prospectos.index') }}" class="ik-back">&larr; Volver a prospectos</a>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mt-3 mb-4">
    <div class="d-flex align-items-center gap-3">
        <span class="ik-avatar ik-avatar-lg">{{ iniciales($p->nombre) }}</span>
        <div>
            <h1 class="ik-title">{{ $p->nombre }}</h1>
            <div class="ik-subtitle mt-1">
                {{ $p->empresa ? $p->empresa.' · ' : '' }}{{ $p->servicio->label() }} · {{ soles($p->valor_estimado) }}
            </div>
        </div>
    </div>
    <div class="d-flex gap-2">
        @if ($waUrl = $p->whatsappUrl(auth()->user()))
            <a href="{{ $waUrl }}" target="_blank" rel="noopener noreferrer" class="btn btn-primary btn-whatsapp"
               title="Abre WhatsApp con un mensaje de seguimiento listo para enviar">
                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true">
                    <path d="M13.601 2.326A7.85 7.85 0 0 0 7.994 0C3.627 0 .068 3.558.064 7.926c0 1.399.366 2.76 1.057 3.965L0 16l4.204-1.102a7.9 7.9 0 0 0 3.79.965h.004c4.368 0 7.926-3.558 7.93-7.93A7.9 7.9 0 0 0 13.6 2.326zM7.994 14.521a6.6 6.6 0 0 1-3.356-.92l-.24-.144-2.494.654.666-2.433-.156-.251a6.56 6.56 0 0 1-1.007-3.505c0-3.626 2.957-6.584 6.591-6.584a6.56 6.56 0 0 1 4.66 1.931 6.56 6.56 0 0 1 1.928 4.66c-.004 3.639-2.961 6.592-6.592 6.592m3.615-4.934c-.197-.099-1.17-.578-1.353-.646-.182-.065-.315-.099-.445.099-.133.197-.513.646-.627.775-.114.133-.232.148-.43.05-.197-.1-.836-.308-1.592-.985-.59-.525-.985-1.175-1.103-1.372-.114-.198-.011-.304.088-.403.087-.088.197-.232.296-.346.1-.114.133-.198.198-.33.065-.134.034-.248-.015-.347-.05-.099-.445-1.076-.612-1.47-.16-.389-.323-.335-.445-.34-.114-.007-.247-.007-.38-.007a.73.73 0 0 0-.529.247c-.182.198-.691.677-.691 1.654s.71 1.916.81 2.049c.098.133 1.394 2.132 3.383 2.992.47.205.84.326 1.129.418.475.152.904.129 1.246.08.38-.058 1.171-.48 1.338-.943.164-.464.164-.86.114-.943-.049-.084-.182-.133-.38-.232"/>
                </svg>WhatsApp
            </a>
        @endif
        @can('update', $p)
            <a href="{{ route('prospectos.edit', $p) }}" class="btn btn-claro">Editar</a>
        @endcan
    </div>
</div>

{{-- Pasos del embudo y situación --}}
<div class="card mb-4">
    <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-3 py-3">
        <div class="ik-pasos">
            @foreach ($pasos as $i => $paso)
                @php
                    $clase = $i < $indiceActual ? 'hecho' : ($i === $indiceActual ? 'actual' : 'pendiente');
                    if ($p->estado === Estado::Ganado && $paso === Estado::Ganado) { $clase = 'hecho'; }
                    if ($p->estado === Estado::Perdido && $i === $indiceActual) { $clase = 'hecho'; }
                @endphp
                <span class="ik-paso {{ $clase }}">
                    <span class="ik-paso-icono">@if ($clase === 'hecho')&#10003;@else{{ $i + 1 }}@endif</span>
                    {{ $paso->label() }}
                </span>
            @endforeach
            @if ($p->estado === Estado::Perdido)
                <span class="ik-paso perdido actual"><span class="ik-paso-icono">&#10005;</span>Perdido</span>
            @endif
        </div>
        <span class="ik-pill {{ $clasePill }}">
            {{ $situacion.$sufijoSituacion }}
        </span>
    </div>
</div>

<div class="row g-4">
    {{-- Columna principal --}}
    <div class="col-lg-8">
        @if ($puedeEditar)
            @if ($p->estado->esAbierto())
                <div class="card card-destacada mb-4" id="registrar-contacto">
                    <div class="card-body">
                        <div class="card-title-ik">Registrar contacto realizado</div>
                        @if ($errors->contacto->has('general'))<div class="alert alert-danger py-2">{{ $errors->contacto->first('general') }}</div>@endif
                        <form method="POST" action="{{ route('prospectos.contacto', $p) }}" novalidate>
                            @csrf
                            <input type="hidden" name="_form" value="contacto">
                            <div class="row g-3">
                                <div class="col-sm-4">
                                    <label class="form-label" for="c_fecha">Fecha</label>
                                    <input type="date" id="c_fecha" name="fecha" max="{{ today()->toDateString() }}"
                                           value="{{ $old('contacto', 'fecha', today()->toDateString()) }}"
                                           class="form-control @if ($errors->contacto->has('fecha')) is-invalid @endif">
                                    @if ($errors->contacto->has('fecha'))<div class="invalid-feedback">{{ $errors->contacto->first('fecha') }}</div>@endif
                                </div>
                                <div class="col-sm-4">
                                    <label class="form-label" for="c_medio">Medio</label>
                                    <select id="c_medio" name="medio" class="form-select @if ($errors->contacto->has('medio')) is-invalid @endif">
                                        @foreach (Medio::opcionesManuales() as $valor => $etiqueta)
                                            <option value="{{ $valor }}" @selected($old('contacto', 'medio') === $valor)>{{ $etiqueta }}</option>
                                        @endforeach
                                    </select>
                                    @if ($errors->contacto->has('medio'))<div class="invalid-feedback">{{ $errors->contacto->first('medio') }}</div>@endif
                                </div>
                                <div class="col-sm-4">
                                    <label class="form-label" for="c_estado">Nuevo estado</label>
                                    <select id="c_estado" name="nuevo_estado" class="form-select @if ($errors->contacto->has('nuevo_estado')) is-invalid @endif">
                                        @foreach ([...Estado::abiertos(), Estado::Ganado] as $e)
                                            @continue($e === Estado::Nuevo)
                                            <option value="{{ $e->value }}" @selected($estadoContacto === $e->value)>{{ $e->label() }}</option>
                                        @endforeach
                                    </select>
                                    @if ($errors->contacto->has('nuevo_estado'))<div class="invalid-feedback">{{ $errors->contacto->first('nuevo_estado') }}</div>@endif
                                </div>
                                <div class="col-12">
                                    <label class="form-label" for="c_resumen">¿Qué se conversó?</label>
                                    <textarea id="c_resumen" name="resumen" rows="3" maxlength="5000" placeholder="Qué se habló o acordó"
                                              class="form-control @if ($errors->contacto->has('resumen')) is-invalid @endif">{{ $old('contacto', 'resumen') }}</textarea>
                                    @if ($errors->contacto->has('resumen'))<div class="invalid-feedback">{{ $errors->contacto->first('resumen') }}</div>@endif
                                </div>
                                <div class="col-7 col-sm-4">
                                    <label class="form-label" for="c_seg">Próximo seguimiento</label>
                                    <input type="date" id="c_seg" name="proximo_seguimiento"
                                           value="{{ $old('contacto', 'proximo_seguimiento') }}"
                                           class="form-control @if ($errors->contacto->has('proximo_seguimiento')) is-invalid @endif">
                                    @if ($errors->contacto->has('proximo_seguimiento'))<div class="invalid-feedback">{{ $errors->contacto->first('proximo_seguimiento') }}</div>@endif
                                </div>
                                <div class="col-5 col-sm-3">
                                    <label class="form-label" for="c_hora">Hora <span class="text-muted fw-normal">(opcional)</span></label>
                                    <input type="time" id="c_hora" name="hora_seguimiento"
                                           value="{{ $old('contacto', 'hora_seguimiento') }}"
                                           class="form-control @if ($errors->contacto->has('hora_seguimiento')) is-invalid @endif">
                                    @if ($errors->contacto->has('hora_seguimiento'))<div class="invalid-feedback">{{ $errors->contacto->first('hora_seguimiento') }}</div>@endif
                                </div>
                                <div class="col-sm-5 d-flex align-items-end justify-content-sm-end">
                                    <button class="btn btn-primary px-4">Guardar contacto</button>
                                </div>
                                <div class="col-12 form-text mt-1">
                                    Si dejas la fecha vacía se calcula sola: Contactado +{{ dias_texto(Estado::Contactado->diasSeguimiento()) }},
                                    Cotización enviada +{{ dias_texto(Estado::CotizacionEnviada->diasSeguimiento()) }},
                                    Negociación +{{ dias_texto(Estado::Negociacion->diasSeguimiento()) }}. Ganado no lleva seguimiento.
                                    La hora es opcional y solo se guarda si eliges la fecha.
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            @else
                <div class="card mb-4">
                    <div class="card-body">
                        <div class="card-title-ik">Reabrir oportunidad</div>
                        @if ($errors->reabrir->has('general'))<div class="alert alert-danger py-2">{{ $errors->reabrir->first('general') }}</div>@endif
                        <form method="POST" action="{{ route('prospectos.reabrir', $p) }}" class="d-flex flex-wrap gap-2 align-items-start">
                            @csrf @method('PATCH')
                            <input type="hidden" name="_form" value="reabrir">
                            <div class="flex-grow-1">
                                <select name="estado" class="form-select @if ($errors->reabrir->has('estado')) is-invalid @endif" aria-label="Estado al reabrir">
                                    @foreach (Estado::abiertos() as $e)
                                        <option value="{{ $e->value }}" @selected($old('reabrir', 'estado', 'contactado') === $e->value)>
                                            {{ $e->label() }} (seguimiento en {{ dias_texto($e->diasSeguimiento()) }})
                                        </option>
                                    @endforeach
                                </select>
                                @if ($errors->reabrir->has('estado'))
                                    <div class="invalid-feedback">{{ $errors->reabrir->first('estado') }}</div>
                                @endif
                            </div>
                            <button class="btn btn-outline-primary">Reabrir</button>
                        </form>
                    </div>
                </div>
            @endif
        @endif

        <div class="card">
            <div class="card-body">
                <div class="card-title-ik">Historial</div>
                <ul class="ik-timeline">
                    @foreach ($eventos as $ev)
                        @if ($ev['tipo'] === 'contacto')
                            @php($c = $ev['item'])
                            <li class="@if ($c->medio->esEntrante()) entrante @endif">
                                <div class="d-flex flex-wrap align-items-center gap-2">
                                    <span class="titulo">{{ $tituloContacto($c->medio) }}</span>
                                    @if ($c->medio->esEntrante())
                                        <span class="ik-pill ik-pill-warning">Formulario web</span>
                                    @elseif ($ev['estado'])
                                        @include('partials.estado', ['estado' => $ev['estado']])
                                    @endif
                                </div>
                                <div class="fecha">{{ Str::ucfirst($c->fecha->translatedFormat('D j \d\e F')) }}</div>
                                <div class="detalle mt-1">{{ $c->resumen }}</div>
                                <div class="meta mt-1">
                                    @if ($c->proximo_seguimiento)Siguiente seguimiento: {{ seguimiento_texto($c->proximo_seguimiento, $c->hora_seguimiento) }} · @endif
                                    {{ $c->medio->esEntrante() ? 'Cliente (web)' : 'por '.($c->usuario?->name ?? '—') }}
                                </div>
                            </li>
                        @else
                            @php($h = $ev['item'])
                            <li class="@if ($h->estado_nuevo === Estado::Perdido && ! $h->esCambioDeResponsable()) perdido @endif">
                                @if ($h->esCambioDeResponsable())
                                    <div class="titulo">Cambio de responsable</div>
                                    <div class="fecha">{{ Str::ucfirst($h->fecha->translatedFormat('D j \d\e F')) }}</div>
                                    <div class="detalle mt-1">{{ Str::after((string) $h->nota, 'Responsable: ') }}</div>
                                    <div class="meta mt-1">por {{ $h->usuario?->name ?? '—' }}</div>
                                @elseif ($h->estado_anterior === null)
                                    <div class="d-flex flex-wrap align-items-center gap-2">
                                        <span class="titulo">Prospecto registrado</span>
                                        @include('partials.estado', ['estado' => $h->estado_nuevo])
                                    </div>
                                    <div class="fecha">{{ Str::ucfirst($h->fecha->translatedFormat('D j \d\e F')) }}</div>
                                    <div class="meta mt-1">Origen: {{ $p->origen->label() }} · registrado por {{ $h->usuario?->name ?? 'el sistema' }}</div>
                                @else
                                    <div class="d-flex flex-wrap align-items-center gap-2">
                                        <span class="titulo">Cambio de estado</span>
                                        <span class="ik-chip @if ($h->estado_nuevo === Estado::Ganado) ik-chip-ganado @elseif ($h->estado_nuevo === Estado::Perdido) ik-chip-perdido @endif">
                                            {{ $h->estado_anterior->label() }} &rarr; {{ $h->estado_nuevo->label() }}
                                        </span>
                                    </div>
                                    <div class="fecha">{{ Str::ucfirst($h->fecha->translatedFormat('D j \d\e F')) }}</div>
                                    @if ($h->nota)<div class="detalle mt-1">{{ $h->nota }}</div>@endif
                                    <div class="meta mt-1">por {{ $h->usuario?->name ?? '—' }}</div>
                                @endif
                            </li>
                        @endif
                    @endforeach
                </ul>
            </div>
        </div>
    </div>

    {{-- Columna lateral --}}
    <div class="col-lg-4">
        <div class="card mb-3">
            <div class="card-body">
                <div class="card-title-ik">Datos</div>
                <div class="ik-dato">
                    <div class="ik-field-label">Teléfono</div>
                    <div class="valor">{{ $p->telefono ?: '—' }}</div>
                    @if ($p->telefono && ! $p->numeroWhatsapp())
                        <div class="form-text mt-0">No parece un celular; para WhatsApp use 9 dígitos o el formato +código.</div>
                    @endif
                </div>
                <div class="ik-dato">
                    <div class="ik-field-label">Correo</div>
                    <div class="valor">@if ($p->email)<a href="mailto:{{ $p->email }}">{{ $p->email }}</a>@else — @endif</div>
                </div>
                <div class="ik-dato"><div class="ik-field-label">Origen</div><div class="valor">{{ $p->origen->label() }}</div></div>
                <div class="ik-dato"><div class="ik-field-label">Responsable</div><div class="valor">{{ $p->responsable?->name ?? 'Sin asignar' }}</div></div>
                <div class="ik-dato"><div class="ik-field-label">Contactos realizados</div><div class="valor">{{ $total_contactos }}</div></div>
                <div class="ik-dato">
                    <div class="ik-field-label">Días desde el registro</div>
                    <div class="valor">{{ $dias_en_embudo }} <span class="text-muted small">· registrado el {{ fecha_corta($p->created_at) }}</span></div>
                </div>
                @if ($p->estado->esAbierto())
                    <div class="ik-dato">
                        <div class="ik-field-label">Días sin contacto</div>
                        <div class="valor">{{ $dias_sin_contacto }} <span class="text-muted small">· último el {{ fecha_corta($ultimo_contacto) }}</span></div>
                    </div>
                    <div class="ik-dato"><div class="ik-field-label">Próximo seguimiento</div><div class="valor">{{ seguimiento_texto($p->proximo_seguimiento, $p->hora_seguimiento) }}</div></div>
                @endif
                @if ($p->motivo_perdida)
                    <div class="ik-dato"><div class="ik-field-label text-danger">Motivo de pérdida</div><div class="valor text-danger">{{ $p->motivo_perdida }}</div></div>
                @endif
            </div>
        </div>

        @if ($p->notas)
            <div class="card mb-3">
                <div class="card-body">
                    <div class="card-title-ik mb-2">Notas</div>
                    <div class="text-muted" style="white-space: pre-line">{{ $p->notas }}</div>
                </div>
            </div>
        @endif

        @if ($puedeEditar && $p->estado->esAbierto())
            <div class="card">
                <div class="card-body">
                    <div class="card-title-ik">Reprogramar</div>
                    @if ($errors->reprogramar->has('general'))<div class="alert alert-danger py-2">{{ $errors->reprogramar->first('general') }}</div>@endif
                    @if ($errors->perdido->has('general'))<div class="alert alert-danger py-2">{{ $errors->perdido->first('general') }}</div>@endif
                    <form method="POST" action="{{ route('prospectos.reprogramar', $p) }}">
                        @csrf @method('PATCH')
                        <input type="hidden" name="_form" value="reprogramar">
                        <div class="row g-2">
                            <div class="col-7">
                                <label class="form-label" for="r_fecha">Nueva fecha</label>
                                <input type="date" id="r_fecha" name="proximo_seguimiento" min="{{ today()->toDateString() }}" required
                                       value="{{ $old('reprogramar', 'proximo_seguimiento', $p->proximo_seguimiento?->toDateString()) }}"
                                       class="form-control @if ($errors->reprogramar->has('proximo_seguimiento')) is-invalid @endif">
                                @if ($errors->reprogramar->has('proximo_seguimiento'))
                                    <div class="invalid-feedback">{{ $errors->reprogramar->first('proximo_seguimiento') }}</div>
                                @endif
                            </div>
                            <div class="col-5">
                                <label class="form-label" for="r_hora">Hora</label>
                                <input type="time" id="r_hora" name="hora_seguimiento"
                                       value="{{ $old('reprogramar', 'hora_seguimiento', $p->hora_seguimiento ? substr($p->hora_seguimiento, 0, 5) : '') }}"
                                       class="form-control @if ($errors->reprogramar->has('hora_seguimiento')) is-invalid @endif">
                                @if ($errors->reprogramar->has('hora_seguimiento'))
                                    <div class="invalid-feedback">{{ $errors->reprogramar->first('hora_seguimiento') }}</div>
                                @endif
                            </div>
                        </div>
                        <div class="d-flex gap-2 mt-3">
                            <button class="btn btn-outline-primary flex-fill">Reprogramar</button>
                            <button type="button" class="btn btn-outline-danger flex-fill" data-bs-toggle="modal" data-bs-target="#modal-perdido">Marcar perdido</button>
                        </div>
                    </form>
                </div>
            </div>

            <div class="modal fade" id="modal-perdido" tabindex="-1" aria-labelledby="modal-perdido-titulo" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <form method="POST" action="{{ route('prospectos.perdido', $p) }}" class="modal-content">
                        @csrf @method('PATCH')
                        <input type="hidden" name="_form" value="perdido">
                        <div class="modal-header border-0 pb-0">
                            <h2 class="modal-title fs-5 fw-bold" id="modal-perdido-titulo">Marcar como perdido</h2>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                        </div>
                        <div class="modal-body">
                            <p class="text-muted small">La oportunidad se cerrará y saldrá de los recordatorios. Podrás reabrirla después.</p>
                            <label class="form-label" for="p_motivo">Motivo (obligatorio)</label>
                            <input type="text" id="p_motivo" name="motivo" maxlength="255" required
                                   value="{{ $old('perdido', 'motivo') }}"
                                   class="form-control @if ($errors->perdido->has('motivo')) is-invalid @endif">
                            @if ($errors->perdido->has('motivo'))
                                <div class="invalid-feedback">{{ $errors->perdido->first('motivo') }}</div>
                            @endif
                        </div>
                        <div class="modal-footer border-0 pt-0">
                            <button type="button" class="btn btn-claro" data-bs-dismiss="modal">Cancelar</button>
                            <button class="btn btn-danger">Marcar perdido</button>
                        </div>
                    </form>
                </div>
            </div>
            @if ($errors->perdido->has('motivo'))
                @push('scripts')
                    <script>document.addEventListener('DOMContentLoaded', () => new bootstrap.Modal('#modal-perdido').show());</script>
                @endpush
            @endif
        @endif
    </div>
</div>
@endsection
