<x-mail::message>
@if ($accion === 'creado')
# Nuevo prospecto desde la web

Llegó una solicitud por el formulario de interkambio.pe y se registró como prospecto
**#{{ $prospecto->id }}**.
@else
# Un prospecto volvió a escribir

**{{ $prospecto->nombre }}** (#{{ $prospecto->id }}) ya estaba registrado y envió un nuevo mensaje por el
formulario de interkambio.pe. Quedó en el historial de su ficha.
@if ($prospecto->estado->esCerrado())

**La oportunidad está cerrada ({{ $prospecto->estado->label() }}).** No se reabrió: revise la ficha y
decida si conviene reabrirla.
@endif
@endif

<x-mail::panel>
**Nombre:** {{ $prospecto->nombre }}<br>
**Correo:** {{ $prospecto->email ?: '—' }}<br>
@if ($prospecto->telefono)
**Teléfono:** {{ $prospecto->telefono }}<br>
@endif
**Servicio:** {{ $prospecto->servicio->label() }}<br>
**Estado:** {{ $prospecto->estado->label() }}<br>
**Responsable:** {{ $prospecto->responsable?->name ?? 'Sin asignar' }}<br>
**Próximo seguimiento:** {{ fecha_corta($prospecto->proximo_seguimiento) }}
</x-mail::panel>

@if ($asunto !== '')
**Asunto:** {{ $asunto }}
@endif

@if ($mensaje !== '')
**Mensaje:**

{{ $mensaje }}
@endif

<x-mail::button :url="route('prospectos.show', $prospecto)">
Abrir la ficha
</x-mail::button>

{{ config('app.name') }}
</x-mail::message>
