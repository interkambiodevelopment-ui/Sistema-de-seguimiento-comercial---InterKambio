<x-mail::message>
# Tienes un prospecto nuevo a tu cargo

{{ $asignadoPor?->name ?? 'El administrador' }} te asignó a **{{ $prospecto->nombre }}**@if ($prospecto->empresa) ({{ $prospecto->empresa }})@endif.
@if ($anterior)
Antes estaba a cargo de {{ $anterior }}: revisa el historial de la ficha para continuar desde donde quedó.
@endif

<x-mail::panel>
**Servicio:** {{ $prospecto->servicio->label() }}<br>
**Estado:** {{ $prospecto->estado->label() }}<br>
**Valor estimado:** {{ soles($prospecto->valor_estimado) }}<br>
@if ($prospecto->telefono)
**Teléfono:** {{ $prospecto->telefono }}<br>
@endif
**Correo:** {{ $prospecto->email ?: '—' }}<br>
**Próximo seguimiento:** {{ fecha_corta($prospecto->proximo_seguimiento) }}
</x-mail::panel>

<x-mail::button :url="route('prospectos.show', $prospecto)">
Abrir la ficha
</x-mail::button>

{{ config('app.name') }}
</x-mail::message>
