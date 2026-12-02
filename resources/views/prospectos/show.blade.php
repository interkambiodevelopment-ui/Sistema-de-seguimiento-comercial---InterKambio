@extends('layouts.app')

@php
    /** @var \App\Models\Prospecto $p */
    $p = $prospecto;
    // Valor anterior de un campo solo si el envío fallido fue de ese formulario
    $old = fn (string $form, string $campo, $defecto = '') => old('_form') === $form ? old($campo, $defecto) : $defecto;
    $colorSituacion = match (true) {
        str_contains($situacion, 'VENCIDO') => 'danger',
        str_contains($situacion, 'HOY') => 'warning',
        str_starts_with($situacion, 'Próximo') => 'primary',
        $p->estado === App\Enums\Estado::Ganado => 'success',
        $p->estado === App\Enums\Estado::Perdido => 'danger',
        default => 'secondary',
    };
@endphp

@section('titulo', $p->nombre)

@section('contenido')
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
    <div>
        <a href="{{ route('prospectos.index') }}" class="small">&larr; Prospectos</a>
        <h1 class="h4 mb-0">#{{ $p->id }} {{ $p->nombre }} @if ($p->empresa)<span class="text-muted">· {{ $p->empresa }}</span>@endif</h1>
    </div>
    <div class="d-flex gap-2">
        @can('update', $p)
            <a href="{{ route('prospectos.edit', $p) }}" class="btn btn-outline-primary btn-sm">Editar datos</a>
        @endcan
        @can('delete', $p)
            <form method="POST" action="{{ route('prospectos.destroy', $p) }}"
                  onsubmit="return confirm('¿Eliminar este prospecto con todo su historial? Esta acción no se puede deshacer.')">
                @csrf @method('DELETE')
                <button class="btn btn-outline-danger btn-sm">Eliminar</button>
            </form>
        @endcan
    </div>
</div>

<div class="row g-3">
    {{-- Columna izquierda: datos y situación --}}
    <div class="col-lg-5">
        <div class="card shadow-sm mb-3">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    @include('partials.estado', ['estado' => $p->estado])
                    <span class="badge text-bg-{{ $colorSituacion }} fs-6">{{ $situacion }}</span>
                </div>
                <div class="row text-center my-3 g-2">
                    <div class="col-4"><div class="fs-4 fw-bold">{{ $dias_sin_contacto }}</div><div class="small text-muted">días sin contacto</div></div>
                    <div class="col-4"><div class="fs-4 fw-bold">{{ $dias_en_embudo }}</div><div class="small text-muted">días en el embudo</div></div>
                    <div class="col-4"><div class="fs-4 fw-bold">{{ $total_contactos }}</div><div class="small text-muted">contactos</div></div>
                </div>
                <dl class="row mb-0 small">
                    <dt class="col-5">Servicio</dt><dd class="col-7">{{ $p->servicio->label() }}</dd>
                    <dt class="col-5">Valor estimado</dt><dd class="col-7">{{ soles($p->valor_estimado) }}</dd>
                    <dt class="col-5">Próximo seguimiento</dt><dd class="col-7">{{ fecha_corta($p->proximo_seguimiento) }}</dd>
                    <dt class="col-5">Último contacto</dt><dd class="col-7">{{ fecha_corta($ultimo_contacto) }}</dd>
                    <dt class="col-5">Teléfono</dt><dd class="col-7">{{ $p->telefono ?: '—' }}</dd>
                    <dt class="col-5">Correo</dt><dd class="col-7">{{ $p->email ?: '—' }}</dd>
                    <dt class="col-5">Origen</dt><dd class="col-7">{{ $p->origen->label() }}</dd>
                    <dt class="col-5">Responsable</dt><dd class="col-7">{{ $p->responsable?->name ?? 'Sin asignar' }}</dd>
                    <dt class="col-5">Registrado</dt><dd class="col-7">{{ fecha_corta($p->created_at) }}</dd>
                    @if ($p->motivo_perdida)
                        <dt class="col-5 text-danger">Motivo de pérdida</dt><dd class="col-7 text-danger">{{ $p->motivo_perdida }}</dd>
                    @endif
                    @if ($p->notas)
                        <dt class="col-12 mt-2">Notas</dt><dd class="col-12 text-pre">{{ $p->notas }}</dd>
                    @endif
                </dl>
            </div>
        </div>

        @can('update', $p)
            @if ($p->estado->esAbierto())
                {{-- Reprogramar --}}
                <div class="card shadow-sm mb-3">
                    <div class="card-header"><strong>Reprogramar seguimiento</strong></div>
                    <div class="card-body">
                        @if ($errors->reprogramar->has('general'))<div class="alert alert-danger py-2">{{ $errors->reprogramar->first('general') }}</div>@endif
                        <form method="POST" action="{{ route('prospectos.reprogramar', $p) }}" class="d-flex gap-2 align-items-start">
                            @csrf @method('PATCH')
                            <input type="hidden" name="_form" value="reprogramar">
                            <div class="flex-grow-1">
                                <input type="date" name="proximo_seguimiento" min="{{ today()->toDateString() }}" required
                                       value="{{ $old('reprogramar', 'proximo_seguimiento', $p->proximo_seguimiento?->toDateString()) }}"
                                       class="form-control @if ($errors->reprogramar->has('proximo_seguimiento')) is-invalid @endif" aria-label="Nueva fecha">
                                @if ($errors->reprogramar->has('proximo_seguimiento'))
                                    <div class="invalid-feedback">{{ $errors->reprogramar->first('proximo_seguimiento') }}</div>
                                @endif
                            </div>
                            <button class="btn btn-outline-primary">Reprogramar</button>
                        </form>
                    </div>
                </div>

                {{-- Marcar como perdido --}}
                <div class="card shadow-sm mb-3 border-danger-subtle">
                    <div class="card-header"><strong>Marcar como perdido</strong></div>
                    <div class="card-body">
                        @if ($errors->perdido->has('general'))<div class="alert alert-danger py-2">{{ $errors->perdido->first('general') }}</div>@endif
                        <form method="POST" action="{{ route('prospectos.perdido', $p) }}"
                              onsubmit="return confirm('¿Marcar esta oportunidad como perdida?')">
                            @csrf @method('PATCH')
                            <input type="hidden" name="_form" value="perdido">
                            <div class="d-flex gap-2 align-items-start">
                                <div class="flex-grow-1">
                                    <input type="text" name="motivo" maxlength="255" required placeholder="Motivo (obligatorio)"
                                           value="{{ $old('perdido', 'motivo') }}"
                                           class="form-control @if ($errors->perdido->has('motivo')) is-invalid @endif" aria-label="Motivo de la pérdida">
                                    @if ($errors->perdido->has('motivo'))
                                        <div class="invalid-feedback">{{ $errors->perdido->first('motivo') }}</div>
                                    @endif
                                </div>
                                <button class="btn btn-outline-danger">Marcar perdido</button>
                            </div>
                        </form>
                    </div>
                </div>
            @else
                {{-- Reabrir --}}
                <div class="card shadow-sm mb-3">
                    <div class="card-header"><strong>Reabrir oportunidad</strong></div>
                    <div class="card-body">
                        @if ($errors->reabrir->has('general'))<div class="alert alert-danger py-2">{{ $errors->reabrir->first('general') }}</div>@endif
                        <form method="POST" action="{{ route('prospectos.reabrir', $p) }}" class="d-flex gap-2 align-items-start">
                            @csrf @method('PATCH')
                            <input type="hidden" name="_form" value="reabrir">
                            <div class="flex-grow-1">
                                <select name="estado" class="form-select @if ($errors->reabrir->has('estado')) is-invalid @endif" aria-label="Estado al reabrir">
                                    @foreach (App\Enums\Estado::abiertos() as $e)
                                        <option value="{{ $e->value }}" @selected($old('reabrir', 'estado', 'contactado') === $e->value)>
                                            {{ $e->label() }} (seguimiento en {{ $e->diasSeguimiento() }} día(s))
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
        @endcan
    </div>

    {{-- Columna derecha: registrar contacto e historiales --}}
    <div class="col-lg-7">
        @can('update', $p)
            @if ($p->estado->esAbierto())
                <div class="card shadow-sm mb-3 border-primary-subtle">
                    <div class="card-header bg-primary text-white"><strong>Registrar contacto realizado</strong></div>
                    <div class="card-body">
                        @if ($errors->contacto->has('general'))<div class="alert alert-danger py-2">{{ $errors->contacto->first('general') }}</div>@endif
                        <form method="POST" action="{{ route('prospectos.contacto', $p) }}" novalidate>
                            @csrf
                            <input type="hidden" name="_form" value="contacto">
                            <div class="row g-2">
                                <div class="col-sm-4">
                                    <label class="form-label small mb-1" for="c_fecha">Fecha del contacto</label>
                                    <input type="date" id="c_fecha" name="fecha" max="{{ today()->toDateString() }}"
                                           value="{{ $old('contacto', 'fecha', today()->toDateString()) }}"
                                           class="form-control @if ($errors->contacto->has('fecha')) is-invalid @endif">
                                    @if ($errors->contacto->has('fecha'))<div class="invalid-feedback">{{ $errors->contacto->first('fecha') }}</div>@endif
                                </div>
                                <div class="col-sm-4">
                                    <label class="form-label small mb-1" for="c_medio">Medio</label>
                                    <select id="c_medio" name="medio" class="form-select @if ($errors->contacto->has('medio')) is-invalid @endif">
                                        @foreach (App\Enums\Medio::opciones() as $valor => $etiqueta)
                                            <option value="{{ $valor }}" @selected($old('contacto', 'medio') === $valor)>{{ $etiqueta }}</option>
                                        @endforeach
                                    </select>
                                    @if ($errors->contacto->has('medio'))<div class="invalid-feedback">{{ $errors->contacto->first('medio') }}</div>@endif
                                </div>
                                <div class="col-sm-4">
                                    <label class="form-label small mb-1" for="c_estado">Nuevo estado</label>
                                    <select id="c_estado" name="nuevo_estado" class="form-select @if ($errors->contacto->has('nuevo_estado')) is-invalid @endif">
                                        <option value="">Mantener ({{ $p->estado === App\Enums\Estado::Nuevo ? 'pasa a Contactado' : $p->estado->label() }})</option>
                                        @foreach ([...App\Enums\Estado::abiertos(), App\Enums\Estado::Ganado] as $e)
                                            @continue($e === App\Enums\Estado::Nuevo)
                                            <option value="{{ $e->value }}" @selected($old('contacto', 'nuevo_estado') === $e->value)>{{ $e->label() }}</option>
                                        @endforeach
                                    </select>
                                    @if ($errors->contacto->has('nuevo_estado'))<div class="invalid-feedback">{{ $errors->contacto->first('nuevo_estado') }}</div>@endif
                                </div>
                                <div class="col-12">
                                    <label class="form-label small mb-1" for="c_resumen">Resumen <span class="text-danger">*</span></label>
                                    <textarea id="c_resumen" name="resumen" rows="2" maxlength="5000" placeholder="Qué se habló o acordó"
                                              class="form-control @if ($errors->contacto->has('resumen')) is-invalid @endif">{{ $old('contacto', 'resumen') }}</textarea>
                                    @if ($errors->contacto->has('resumen'))<div class="invalid-feedback">{{ $errors->contacto->first('resumen') }}</div>@endif
                                </div>
                                <div class="col-sm-6">
                                    <label class="form-label small mb-1" for="c_seg">Próximo seguimiento</label>
                                    <input type="date" id="c_seg" name="proximo_seguimiento"
                                           value="{{ $old('contacto', 'proximo_seguimiento') }}"
                                           class="form-control @if ($errors->contacto->has('proximo_seguimiento')) is-invalid @endif">
                                    @if ($errors->contacto->has('proximo_seguimiento'))<div class="invalid-feedback">{{ $errors->contacto->first('proximo_seguimiento') }}</div>@endif
                                    <div class="form-text">
                                        Vacío = automático: Contactado +{{ App\Enums\Estado::Contactado->diasSeguimiento() }} días,
                                        Cotización enviada +{{ App\Enums\Estado::CotizacionEnviada->diasSeguimiento() }},
                                        Negociación +{{ App\Enums\Estado::Negociacion->diasSeguimiento() }}. Ganado no lleva seguimiento.
                                    </div>
                                </div>
                                <div class="col-sm-6 d-flex align-items-end justify-content-end">
                                    <button class="btn btn-primary">Guardar contacto</button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            @endif
        @endcan

        <div class="card shadow-sm mb-3">
            <div class="card-header"><strong>Historial de contactos</strong> <span class="text-muted">({{ $total_contactos }})</span></div>
            @if ($contactos->isEmpty())
                <div class="card-body text-muted small">Aún no hay contactos registrados.</div>
            @else
                <ul class="list-group list-group-flush">
                    @foreach ($contactos as $c)
                        <li class="list-group-item">
                            <div class="d-flex justify-content-between small">
                                <span><strong>{{ fecha_corta($c->fecha) }}</strong> · {{ $c->medio->label() }}</span>
                                <span class="text-muted">
                                    @if ($c->proximo_seguimiento) Siguiente: {{ fecha_corta($c->proximo_seguimiento) }} · @endif
                                    {{ $c->usuario?->name ?? '—' }}
                                </span>
                            </div>
                            <div class="text-pre">{{ $c->resumen }}</div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>

        <div class="card shadow-sm">
            <div class="card-header"><strong>Historial de estados</strong></div>
            <div class="table-responsive">
                <table class="table table-sm mb-0 tabla-compacta">
                    <thead class="table-light"><tr><th>Fecha</th><th>Cambio</th><th>Nota</th><th>Usuario</th></tr></thead>
                    <tbody>
                    @foreach ($historial as $h)
                        <tr>
                            <td class="text-nowrap">{{ fecha_corta($h->fecha) }}</td>
                            <td class="text-nowrap">
                                @if ($h->estado_anterior){{ $h->estado_anterior->label() }} &rarr; @endif
                                <strong>{{ $h->estado_nuevo->label() }}</strong>
                            </td>
                            <td>{{ $h->nota ?? '' }}</td>
                            <td class="small">{{ $h->usuario?->name ?? '—' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
