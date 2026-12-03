# Modelo de datos

Cuatro tablas principales en MySQL. Un prospecto tiene muchos contactos y muchos cambios de
estado; al borrar un prospecto se borran también sus contactos e historial (cascada). Al borrar
un usuario, sus prospectos quedan sin responsable y sus contactos e historial conservan el
registro sin autor (`NULL`).

```mermaid
erDiagram
    users ||--o{ prospectos : "es responsable de"
    users ||--o{ contactos : "registra"
    users ||--o{ historial_estados : "cambia"
    prospectos ||--o{ contactos : "tiene"
    prospectos ||--o{ historial_estados : "tiene"

    users {
        bigint id PK
        string name
        string email UK "usuario para entrar"
        string password "cifrada (bcrypt)"
        string rol "admin | vendedor"
        timestamps created_at_updated_at
    }
    prospectos {
        bigint id PK
        string nombre "obligatorio"
        string empresa
        string telefono "teléfono o correo obligatorio"
        string email
        string servicio "enum Servicio"
        string origen "enum Origen"
        decimal valor_estimado "12,2 · soles · >= 0"
        string estado "enum Estado"
        text notas
        date proximo_seguimiento "NULL si está cerrada · índice"
        time hora_seguimiento "opcional; solo con fecha elegida"
        string motivo_perdida "obligatorio si Perdido"
        bigint responsable_id FK "users · NULL = visible para todos"
        timestamps created_at_updated_at
    }
    contactos {
        bigint id PK
        bigint prospecto_id FK "cascade"
        bigint user_id FK "quién lo registró"
        date fecha "no futura"
        string medio "enum Medio"
        text resumen "obligatorio"
        date proximo_seguimiento
        time hora_seguimiento "opcional"
        timestamps created_at_updated_at
    }
    historial_estados {
        bigint id PK
        bigint prospecto_id FK "cascade"
        bigint user_id FK "quién hizo el cambio"
        date fecha
        string estado_anterior "NULL al registrar"
        string estado_nuevo
        string nota
    }
```

Además están las tablas estándar de Laravel: `sessions`, `password_reset_tokens`, `cache`,
`cache_locks`, `jobs`, `job_batches`, `failed_jobs` y `migrations`.

## Índices

| Tabla | Índice | Para qué |
|---|---|---|
| prospectos | `proximo_seguimiento` | Recordatorios |
| prospectos | `estado`, `email` | Filtros y control de duplicados |
| contactos | `(prospecto_id, fecha)` | Historial y último contacto |
| historial_estados | `(prospecto_id, fecha)` | Historial de estados |

## Valores de los enums (`app/Enums`)

En la base se guarda el valor (columna izquierda) y en pantalla se muestra la etiqueta.

| Servicio | Etiqueta |
|---|---|
| `diseno_web` | Diseño web |
| `tienda_virtual` | Tienda virtual |
| `catalogo_whatsapp` | Catálogo con WhatsApp |
| `aplicacion_web` | Aplicación web a medida |
| `marketing_digital` | Marketing digital |
| `seo` | Posicionamiento SEO |
| `correos_corporativos` | Correos corporativos |
| `soporte_ti` | Soporte TI (presencial y remoto) |
| `consultoria_informatica` | Consultoría informática |
| `configuracion_firewall` | Configuración de firewall |
| `cableado_red` | Cableado de red |
| `auditoria_ciberseguridad` | Auditoría de ciberseguridad |
| `implementacion_vpn` | Implementación de VPN |

| Estado | Etiqueta | | Origen | Etiqueta | | Medio | Etiqueta |
|---|---|---|---|---|---|---|---|
| `nuevo` | Nuevo | | `whatsapp` | WhatsApp | | `whatsapp` | WhatsApp |
| `contactado` | Contactado | | `formulario_web` | Formulario web | | `llamada` | Llamada |
| `cotizacion_enviada` | Cotización enviada | | `llamada` | Llamada | | `correo` | Correo |
| `negociacion` | Negociación | | `correo` | Correo | | `reunion` | Reunión |
| `ganado` | Ganado | | `redes_sociales` | Redes sociales | | `videollamada` | Videollamada |
| `perdido` | Perdido | | `referido` | Referido | | `formulario_web` | Formulario web ¹ |
| | | | `otro` | Otro | | | |

¹ Lo registra solo la integración con el formulario de interkambio.pe: es un mensaje del cliente,
no un contacto del equipo. No aparece en el formulario de contacto, no cambia el estado y no
cuenta para los «días sin contacto». Ver [integracion-formulario.md](integracion-formulario.md).

Agregar un servicio nuevo es agregar un `case` al enum `App\Enums\Servicio`, sin migración.

## Decisiones

- **El próximo seguimiento se guarda en el prospecto** y no se calcula desde los contactos:
  los recordatorios salen con una sola consulta y se puede reprogramar sin inventar un contacto.
  El último contacto sí se calcula desde `contactos`.
- **Enums en lugar de tablas de catálogo**: los valores válidos viven en un solo lugar del código.
- **Fecha de registro** = `prospectos.created_at`; se usa para los días en el embudo y para los
  estancados cuando aún no hubo contacto.
