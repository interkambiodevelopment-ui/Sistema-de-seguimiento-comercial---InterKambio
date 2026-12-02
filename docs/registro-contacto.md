# Registro de un contacto

Es el paso que mantiene vivo el seguimiento: después de cada llamada, mensaje o reunión se deja
constancia y se agenda el siguiente. Lo implementa `SeguimientoService::registrarContacto()`.

```mermaid
flowchart TD
    A([Usuario envía el formulario<br/>«Registrar contacto realizado»]) --> B{¿Tiene permiso?<br/>ProspectoPolicy}
    B -- No --> X1[403 · Acceso denegado]
    B -- Sí --> C{¿Oportunidad cerrada?<br/>Ganado / Perdido}
    C -- Sí --> X2[Rechazado: «La oportunidad ya está cerrada»]
    C -- No --> D{¿Medio válido, resumen escrito<br/>y fecha no futura?}
    D -- No --> X3[Rechazado con el motivo<br/>y se conserva lo escrito]
    D -- Sí --> E[Estado = el elegido o el actual]
    E --> F{¿Estado = Nuevo?}
    F -- Sí --> F2[Pasa a Contactado]
    F -- No --> G
    F2 --> G{¿Estado = Perdido?}
    G -- Sí --> X4[Rechazado: use «Marcar como perdido»]
    G -- No --> H{¿Estado = Ganado?}
    H -- Sí --> S1[Sin próximo seguimiento]
    H -- No --> I{¿Eligió fecha de<br/>próximo seguimiento?}
    I -- Sí --> J{¿Es posterior a la<br/>fecha del contacto?}
    J -- No --> X5[Rechazado: «debe ser posterior<br/>a la fecha del contacto»]
    J -- Sí --> S2[Usa la fecha elegida]
    I -- No --> S3[Fecha del contacto + plazo del estado<br/>Contactado +3 · Cotización +2 · Negociación +2]
    S1 --> K
    S2 --> K
    S3 --> K
    K[[En una transacción:<br/>1. guarda el contacto con quién lo registró<br/>2. si cambió el estado, fila en historial_estados<br/>3. actualiza estado y próximo seguimiento del prospecto]]
    K --> L([Vuelve a la ficha con<br/>«Contacto registrado. Próximo seguimiento: …»])
```

## Recordatorios

Los recordatorios no se guardan: se calculan al abrir el inicio o al ejecutar
`php artisan seguimiento:recordatorios`, comparando el próximo seguimiento de cada oportunidad
abierta con la fecha de hoy. Por eso un recordatorio desaparece solo cuando se registra el
contacto: la fecha se mueve hacia adelante.

```mermaid
flowchart LR
    P[Oportunidad abierta] --> Q{¿Tiene fecha de<br/>seguimiento?}
    Q -- No --> SF[Sin fecha de seguimiento]
    Q -- Sí --> R{Fecha vs. hoy}
    R -- anterior --> V[Vencidos]
    R -- igual --> H[Para hoy]
    R -- "hasta hoy + 3 días" --> PR[Próximos]
    Q -- Sí --> E{¿Más de 7 días<br/>sin contacto?}
    E -- Sí --> ES[Estancados]
```

Orden dentro de cada grupo: por fecha y, a igual fecha, por valor estimado de mayor a menor.
Si nunca hubo contacto, los días sin contacto se cuentan desde el registro.
