# Interkambio · Sistema de seguimiento comercial

Automatiza el registro, la organización y el seguimiento de clientes potenciales.
Python 3.9+ y SQLite. **No requiere instalar nada** (solo librería estándar).

## Inicio rápido

```bash
python app.py --demo          # crea interkambio.db con datos de ejemplo y abre el sistema
# → abrir http://127.0.0.1:8000
python recordatorios.py       # reporte de recordatorios por consola
python -m unittest -v         # 17 pruebas del flujo con datos de ejemplo
```
Para uso real, ejecute `python app.py` (sin `--demo`) y se creará una base vacía.

## Funciones solicitadas → dónde están

| Requerimiento | Implementación |
|---|---|
| Registrar nuevos prospectos | Formulario **+ Nuevo prospecto** · `crm.crear_prospecto` (valida datos y detecta duplicados por correo/teléfono) |
| Clasificar por tipo de servicio | Campo obligatorio con los 7 servicios del sitio web: Diseño web, Tienda virtual, Catálogo con WhatsApp, Aplicación web a medida, Marketing digital, Posicionamiento SEO, Correos corporativos. Filtro en **Prospectos** y conteo en **Embudo** |
| Registrar contactos y fechas de seguimiento | Ficha del prospecto → **Registrar contacto realizado** (fecha, medio, resumen, nuevo estado, próxima fecha) |
| Generar recordatorios | Pantalla de inicio: **Vencidos / Hoy / Próximos 3 días / Sin fecha** y `recordatorios.py` para correrlo cada mañana |
| Consultar estado de cada oportunidad | Ficha del prospecto: estado, situación del seguimiento, días sin contacto, historial de contactos y de estados |

## Flujo comercial

`Nuevo → Contactado → Cotización enviada → Negociación → Ganado / Perdido`

Reglas automáticas:
- Al registrar un prospecto, el primer seguimiento se programa para **mañana** (o la fecha que elija).
- El primer contacto cambia el estado de *Nuevo* a *Contactado*.
- Si no se indica fecha de seguimiento tras un contacto, se programa sola: Contactado +3 días, Cotización enviada +2, Negociación +2. (Se ajusta en `crm.py`, constante `DIAS_SEGUIMIENTO`).
- *Ganado* y *Perdido* cierran la oportunidad y eliminan sus recordatorios. *Perdido* exige un motivo. Se puede reabrir.
- No se aceptan seguimientos en fecha pasada ni contactos con fecha futura.
- Cada cambio de estado queda en el historial.

## Datos de ejemplo (`seed.py`)

8 prospectos basados en el perfil de clientes de Interkambio (librería, uniformes, consultora, importadora, energía…), con fechas relativas a hoy: 2 seguimientos vencidos, 2 para hoy, 2 próximos, 1 ganado y 1 perdido.

## Resultado de las pruebas

17 pruebas automáticas (`test_crm.py`) cubren: registro y validaciones, duplicados, clasificación por servicio, contactos y reglas de fechas, cierres (ganado/perdido/reabrir), recordatorios vencidos/hoy/próximos, desaparición del recordatorio tras contactar, paso del tiempo, consulta de estado y embudo. **Todas pasan.**
Además se probó la interfaz web de punta a punta (registro, duplicado rechazado, contacto, consulta, filtro, exportación CSV, errores de validación).

## Archivos

- `crm.py` lógica de negocio y base de datos · `app.py` interfaz web · `recordatorios.py` reporte por consola
- `seed.py` datos de ejemplo · `test_crm.py` pruebas

## Mejoras posibles
Envío automático de recordatorios por correo/WhatsApp, usuarios y asignación de vendedores, integración con el formulario de contacto de interkambio.pe (los prospectos entrarían solos), y paso a un servidor compartido (PostgreSQL).
