{{-- Tabla de recordatorios. Recibe: $items (list<App\Services\Recordatorio>), $titulo, $color, $vacio, $mostrar ('retraso'|'faltan'|'sin_contacto') --}}
<div class="card shadow-sm mb-4">
    <div class="card-header bg-{{ $color }} {{ in_array($color, ['warning', 'light']) ? 'text-dark' : 'text-white' }} d-flex justify-content-between">
        <strong>{{ $titulo }}</strong>
        <span class="badge bg-light text-dark">{{ count($items) }}</span>
    </div>
    @if (count($items) === 0)
        <div class="card-body text-muted small">{{ $vacio }}</div>
    @else
        <div class="table-responsive">
            <table class="table table-hover mb-0 tabla-compacta">
                <thead class="table-light">
                <tr>
                    <th>Prospecto</th>
                    <th>Servicio</th>
                    <th>Estado</th>
                    <th class="text-end">Valor</th>
                    <th>Seguimiento</th>
                    <th>Último contacto</th>
                    <th>Responsable</th>
                    <th>Contacto</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($items as $r)
                    @php($p = $r->prospecto)
                    <tr>
                        <td>
                            <a href="{{ route('prospectos.show', $p) }}" class="fw-semibold">#{{ $p->id }} {{ $p->nombre }}</a>
                            @if ($p->empresa)<div class="small text-muted">{{ $p->empresa }}</div>@endif
                        </td>
                        <td>{{ $p->servicio->label() }}</td>
                        <td>@include('partials.estado', ['estado' => $p->estado])</td>
                        <td class="text-end text-nowrap">{{ soles($p->valor_estimado) }}</td>
                        <td class="text-nowrap">
                            {{ fecha_corta($p->proximo_seguimiento) }}
                            @if ($mostrar === 'retraso' && $r->diasRetraso !== null)
                                <div class="small text-danger fw-semibold">{{ $r->diasRetraso }} día(s) de retraso</div>
                            @elseif ($mostrar === 'faltan' && $r->diasRetraso !== null)
                                <div class="small text-muted">en {{ -$r->diasRetraso }} día(s)</div>
                            @endif
                        </td>
                        <td class="text-nowrap">
                            {{ fecha_corta($r->ultimoContacto) }}
                            <div class="small {{ $r->diasSinContacto > config('seguimiento.dias_estancado') ? 'text-danger fw-semibold' : 'text-muted' }}">
                                {{ $r->diasSinContacto }} día(s) sin contacto
                            </div>
                        </td>
                        <td>{{ $p->responsable?->name ?? 'Sin asignar' }}</td>
                        <td class="small">
                            @if ($p->telefono)<div>{{ $p->telefono }}</div>@endif
                            @if ($p->email)<div>{{ $p->email }}</div>@endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
