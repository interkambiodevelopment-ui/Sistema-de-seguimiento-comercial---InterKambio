<x-mail::message>
# Hola, {{ $destinatario->name }}

Estos son tus seguimientos pendientes al **{{ $hoy->format('d/m/Y') }}**.

@php
$secciones = [
    'vencidos' => 'Vencidos',
    'hoy' => 'Para hoy',
    'proximos' => 'Próximos '.$diasProximos.' días',
    'estancados' => 'Estancados (más de '.$diasEstancado.' días sin contacto)',
];
$limpiar = fn ($t) => str_replace(['|', "\n", "\r"], ['/', ' ', ' '], (string) $t);
@endphp
@foreach ($secciones as $clave => $titulo)
@if (count($grupos[$clave] ?? []) > 0)
## {{ $titulo }} ({{ count($grupos[$clave]) }})

<x-mail::table>
| Prospecto | Servicio | Estado | Seguimiento | Contacto |
|:--|:--|:--|:--|:--|
@foreach ($grupos[$clave] as $r)
| [#{{ $r->prospecto->id }} {{ $limpiar($r->prospecto->nombre) }}]({{ route('prospectos.show', $r->prospecto) }}){{ $r->prospecto->empresa ? ' · '.$limpiar($r->prospecto->empresa) : '' }}{{ $r->prospecto->responsable ? '' : ' (sin asignar)' }} | {{ $r->prospecto->servicio->label() }} | {{ $r->prospecto->estado->label() }} | {{ seguimiento_texto($r->prospecto->proximo_seguimiento, $r->prospecto->hora_seguimiento) }}{{ $clave === 'vencidos' ? ' ('.$r->diasRetraso.' d de retraso)' : '' }}{{ $clave === 'estancados' ? ' ('.$r->diasSinContacto.' d sin contacto)' : '' }} | {{ $limpiar($r->prospecto->telefono ?: $r->prospecto->email ?: '-') }} |
@endforeach
</x-mail::table>

@endif
@endforeach
<x-mail::button :url="route('inicio')">
Abrir el sistema de seguimiento
</x-mail::button>

Después de cada contacto, regístralo en la ficha del prospecto para que el recordatorio se actualice.

Saludos,<br>
{{ config('app.name') }}
</x-mail::message>
