# Flujo de estados de una oportunidad

Una oportunidad recorre cuatro estados abiertos y termina en **Ganado** o **Perdido**.
Mientras está abierta tiene una fecha de seguimiento; al cerrarse esa fecha se borra.
La ruta habitual va de izquierda a derecha, pero el sistema no la impone: al registrar un
contacto se puede elegir cualquier estado abierto o Ganado.

```mermaid
stateDiagram-v2
    direction LR
    [*] --> Nuevo : Registrar prospecto (seguimiento mañana o fecha elegida)

    Nuevo --> Contactado : Primer contacto (automático)
    Nuevo --> CotizacionEnviada : Contacto con este estado
    Nuevo --> Negociacion : Contacto con este estado
    Contactado --> CotizacionEnviada : Contacto con este estado
    Contactado --> Negociacion : Contacto con este estado
    CotizacionEnviada --> Negociacion : Contacto con este estado
    CotizacionEnviada --> Contactado : Contacto con este estado
    Negociacion --> CotizacionEnviada : Contacto con este estado

    Nuevo --> Ganado : Contacto con estado Ganado
    Contactado --> Ganado : Contacto con estado Ganado
    CotizacionEnviada --> Ganado : Contacto con estado Ganado
    Negociacion --> Ganado : Contacto con estado Ganado

    Nuevo --> Perdido : Marcar como perdido (motivo obligatorio)
    Contactado --> Perdido : Marcar como perdido
    CotizacionEnviada --> Perdido : Marcar como perdido
    Negociacion --> Perdido : Marcar como perdido

    Ganado --> Contactado : Reabrir (+3 días)
    Perdido --> Contactado : Reabrir (+3 días)
    Ganado --> CotizacionEnviada : Reabrir (+2 días)
    Perdido --> Negociacion : Reabrir (+2 días)

    state "Cotización enviada" as CotizacionEnviada
    state "Negociación" as Negociacion
```

> Reabrir permite elegir **cualquier** estado abierto (Nuevo +1 día, Contactado +3, Cotización
> enviada +2, Negociación +2). En el diagrama solo se dibujan algunas flechas de reapertura para
> que se lea mejor.

| Estado | Significado | Seguimiento por defecto | Cómo se llega |
|---|---|---|---|
| Nuevo | Registrado, aún sin contacto | Mañana | Al registrar el prospecto |
| Contactado | Hubo al menos un contacto | +3 días | Automático en el primer contacto, o elegido |
| Cotización enviada | Se envió la propuesta económica | +2 días | Al registrar un contacto con este estado |
| Negociación | Se discuten alcance, plazo o precio | +2 días | Al registrar un contacto con este estado |
| Ganado | El cliente aceptó | Ninguno | Contacto con estado Ganado |
| Perdido | No se concretó la venta | Ninguno | «Marcar como perdido» con motivo obligatorio |

Los plazos se cambian en `config/seguimiento.php`. Cada cambio de estado queda en
`historial_estados`, junto con quién lo hizo y una nota («Prospecto registrado», «Tras contacto»
o el motivo de la pérdida).
