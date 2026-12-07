# Interkambio · Sistema de seguimiento comercial

Aplicación web para registrar prospectos, clasificarlos por servicio, registrar cada contacto,
agendar el siguiente seguimiento y recibir recordatorios, para que ninguna oportunidad se pierda
por falta de seguimiento.

- **Laravel 12** (PHP 8.2 o superior) · **MySQL 8** en producción · SQLite en memoria para las pruebas
- Vistas Blade con **Bootstrap 5 por CDN**: sin Node ni compilación de frontend
- Zona horaria `America/Lima`, idioma español, montos en soles (S/)
- Pensada para un **hosting compartido con cPanel**: no necesita procesos persistentes, solo un cron

Las reglas de negocio vienen del prototipo en Python de [`referencia/`](referencia/interkambio_crm/),
cuyas 17 pruebas están portadas a [`tests/Unit/SeguimientoServiceTest.php`](tests/Unit/SeguimientoServiceTest.php).

---

## Funciones

| Requerimiento | Dónde está |
|---|---|
| Registrar prospectos | **+ Nuevo prospecto**: valida los datos y rechaza duplicados por correo o teléfono |
| Clasificar por servicio | Diseño web, Tienda virtual, Catálogo con WhatsApp, Aplicación web a medida, Marketing digital, Posicionamiento SEO, Correos corporativos, Soporte TI (presencial y remoto), Consultoría informática, Configuración de firewall, Cableado de red, Auditoría de ciberseguridad, Implementación de VPN. Filtro en **Prospectos** y conteo en **Dashboard** |
| Registrar contactos y fechas de seguimiento | Ficha del prospecto → **Registrar contacto realizado**. El próximo seguimiento lleva fecha y, si se quiere, **hora** (también al reprogramar y en el primer seguimiento de un prospecto nuevo). La hora solo se guarda junto con una fecha elegida; si la fecha se calcula sola o se reprograma sin hora, queda sin hora. En **Hoy** los seguimientos del día se ordenan por hora |
| Recordatorios | **Inicio** (vencidos, para hoy, próximos, estancados, sin fecha), comando `seguimiento:recordatorios` y correo diario a las 8:00 |
| Estado de cada oportunidad | Ficha: estado, situación del seguimiento, días sin contacto, días en el embudo, historiales |
| Usuarios y responsables | Login con correo y contraseña; roles `admin` y `vendedor`; un responsable por prospecto |
| Dashboard | **Dashboard**: tarjetas por grupo (por contactar = abiertos sin ningún contacto del equipo, contactados, en cotización o negociación, vencidos, ganados, perdidos): cada una abre la lista de **Prospectos** con ese grupo y los mismos filtros; cantidad y valor por estado con la tasa de cierre (lo que antes era la pestaña Embudo); rendimiento por vendedor; origen y servicios con su tasa de cierre; registrados y ganados por mes; tiempo promedio de primera respuesta y de cierre. Filtros por fecha de registro, responsable (solo admin), servicio y origen. El vendedor ve solo lo suyo y lo no asignado |
| WhatsApp | Botón **WhatsApp** en la ficha: abre WhatsApp (web o app) con el número y un mensaje de seguimiento ya escrito, mediante un enlace `wa.me` (sin API ni costo). Después de escribirle, registre el contacto en la ficha |
| Formulario de interkambio.pe | `POST /api/formulario` (con token) recibe cada mensaje del formulario «Contáctanos». Persona nueva → prospecto «Formulario web», asignado por turnos entre vendedores. Persona que ya existe → «mensaje del cliente» en su ficha, sin cambiar el estado. Aviso por correo al responsable y a los admin. Ver [integración del formulario](#integración-con-el-formulario-de-interkambiope) |

**Permisos.** El *admin* ve y edita todo, asigna o cambia responsables mientras la oportunidad está abierta, también en plena negociación (desde **Editar**; el cambio queda en el historial y el nuevo responsable recibe un correo). Una venta ganada o perdida ya finalizó y su responsable no cambia, salvo que se reabra. El admin también elimina prospectos y gestiona
usuarios. El *vendedor* ve y edita sus prospectos y los que no tienen responsable. Lo que
registra un vendedor queda a su cargo.

Toda la lógica está en [`app/Services/SeguimientoService.php`](app/Services/SeguimientoService.php),
que usan por igual los controladores, el comando, el seeder y las pruebas.
Diagramas y modelo de datos en [`docs/`](docs/):
[flujo de estados](docs/flujo-estados.md) · [registro de contacto y recordatorios](docs/registro-contacto.md) · [modelo de datos](docs/modelo-datos.md) · [integración del formulario web](docs/integracion-formulario.md).

---

## Requisitos

- PHP **8.2 o superior** con las extensiones `pdo_mysql`, `mbstring`, `openssl`, `tokenizer`, `xml`, `ctype` y `fileinfo` (las habituales de Laravel; para desarrollo con SQLite, `pdo_sqlite`)
- [Composer](https://getcomposer.org/) 2
- MySQL 8 (o MariaDB 10.6 o superior) en producción

## Instalación local

```bash
composer install
cp .env.example .env
php artisan key:generate
```

Edite `.env` con los datos de su MySQL local (`DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`) y cree esa
base vacía. Si prefiere no instalar MySQL, use SQLite:

```bash
# en .env:  DB_CONNECTION=sqlite   (y comente o borre las líneas DB_HOST … DB_PASSWORD)
touch database/database.sqlite      # en Windows PowerShell:  New-Item database/database.sqlite
```

Luego:

```bash
php artisan migrate --seed   # crea las tablas y carga los datos de ejemplo
php artisan serve            # abra http://127.0.0.1:8000
```

Para volver a empezar con datos de ejemplo frescos: `php artisan migrate:fresh --seed`.

### Usuarios de demostración (solo para desarrollo)

> ⚠️ **Solo para desarrollo.** No ejecute el seeder en producción, o elimine estos usuarios y cambie
> las contraseñas antes de usar el sistema con datos reales.

| Rol | Correo | Contraseña |
|---|---|---|
| Administrador | `admin@interkambio.test` | `demo12345` |
| Vendedor | `lucia@interkambio.test` | `demo12345` |
| Vendedor | `martin@interkambio.test` | `demo12345` |

El seeder carga 8 prospectos ficticios con fechas relativas a hoy: 2 seguimientos vencidos, 2 para
hoy, 2 próximos, 1 ganado y 1 perdido. Lucía y Martín tienen prospectos a su cargo y uno queda sin
asignar.

---

## Despliegue en un hosting con cPanel y MySQL

1. **Base de datos.** En cPanel → *Bases de datos MySQL*, cree una base y un usuario, y asigne al
   usuario todos los privilegios sobre la base. Anote los nombres: cPanel les antepone su usuario
   (por ejemplo, `cuenta_interkambio`).

2. **Subir el proyecto fuera de `public_html`**, por ejemplo a `/home/cuenta/interkambio`
   (con Git, el *Administrador de archivos* o FTP). No suba `.env`, `node_modules` ni `database/database.sqlite`.

3. **Apuntar el dominio a la carpeta `public`.** En cPanel → *Dominios*, cree o edite el subdominio
   (por ejemplo, `seguimiento.interkambio.pe`) y ponga como raíz del documento
   `/home/cuenta/interkambio/public`.
   Si es el dominio principal y no puede cambiar su raíz, reemplace `public_html` por un enlace
   simbólico a `public` (`ln -s /home/cuenta/interkambio/public /home/cuenta/public_html`, tras
   respaldar y vaciar `public_html`).

4. **PHP 8.2 o superior.** En cPanel → *Seleccionar versión de PHP* (o *MultiPHP Manager*), elija
   8.2, 8.3 u 8.4 para ese dominio.

5. **Configurar `.env`** en el servidor (copie `.env.example`):

   ```dotenv
   APP_ENV=production
   APP_DEBUG=false
   APP_URL=https://seguimiento.interkambio.pe
   DB_CONNECTION=mysql
   DB_HOST=localhost
   DB_DATABASE=cuenta_interkambio
   DB_USERNAME=cuenta_usuario
   DB_PASSWORD=la-contraseña-de-mysql
   ```

   Más los datos de correo (ver [SMTP](#configuración-del-correo-smtp)).

6. **Instalar y migrar** desde la *Terminal* de cPanel (o por SSH):

   ```bash
   cd ~/interkambio
   composer install --no-dev --optimize-autoloader
   php artisan key:generate        # solo la primera vez
   php artisan migrate --force
   php artisan config:cache && php artisan route:cache && php artisan view:cache
   ```

   Si su plan **no tiene terminal**, use el [deploy desde GitHub](#sin-terminal-deploy-desde-github-git-version-control):
   hace estos mismos pasos al pulsar un botón.

7. **Primer administrador.** Desde la terminal (pide la contraseña sin mostrarla):

   ```bash
   php artisan usuarios:admin
   ```

   No ejecute `--seed` ni `db:seed` en producción: los datos de demostración usan contraseñas
   publicadas en este README (el seeder se niega a correr con `APP_ENV=production`).

   Sin terminal, el deploy desde GitHub lo crea con `php artisan usuarios:admin --inicial` (ver abajo).

   Luego entre al sistema y cree al resto del equipo en **Usuarios**.

8. **Permisos de carpetas**: `storage/` y `bootstrap/cache/` deben poder escribirse (755 suele
   bastar en cPanel).

9. Active **HTTPS** (cPanel → *SSL/TLS Status* → AutoSSL).

### Sin terminal: deploy desde GitHub (Git Version Control)

El repositorio incluye `.cpanel.yml`, que hace que cPanel ejecute `deploy/cpanel.sh` cada vez que
se pulsa **Deploy HEAD Commit**. Ese script busca PHP 8.2+, instala las dependencias con Composer
(descarga `composer.phar` si el servidor no lo tiene), genera `APP_KEY` si está vacío, ejecuta las
migraciones, crea el primer administrador si no existe ninguno, deja todo en caché e instala el
[cron de los recordatorios](#activar-el-cron-recordatorios-automáticos). Lo que muestra queda en
`storage/logs/deploy.log`.

1. **Clonar.** cPanel → *Git™ Version Control* → *Create*. *Clone URL*: la URL del repositorio
   en GitHub; *Repository Path*: `interkambio` (queda en `/home/cuenta/interkambio`). Si el
   repositorio es privado, cPanel necesita una llave de despliegue (*Deploy key*) en GitHub.
2. **Crear `.env`.** Con el *Administrador de archivos* (active *Mostrar archivos ocultos*), copie
   `.env.example` a `.env` dentro de esa carpeta y complételo como en el paso 5. Deje `APP_KEY`
   vacío y agregue, solo para el primer deploy:

   ```dotenv
   ADMIN_INICIAL_NOMBRE="Nombre Apellido"
   ADMIN_INICIAL_EMAIL=correo@interkambio.pe
   ADMIN_INICIAL_PASSWORD=una-contraseña-de-al-menos-8
   ```

3. **Desplegar.** *Git Version Control* → *Manage* → pestaña *Pull or Deploy* → **Deploy HEAD Commit**.
   Revise `storage/logs/deploy.log`: debe terminar en `=== Deploy terminado ===`.
4. **Borre `ADMIN_INICIAL_PASSWORD` del `.env`** en cuanto haya entrado. Las líneas que queden no
   hacen nada: el administrador inicial solo se crea si no hay ninguno.
5. Siga con los pasos 3, 4, 8 y 9 de arriba (raíz del dominio en `.../interkambio/public`, PHP, permisos, HTTPS).

**Actualizar:** *Pull or Deploy* → **Update from Remote** y luego **Deploy HEAD Commit**.
cPanel solo despliega si la carpeta no tiene cambios propios: no edite archivos del proyecto en el
servidor (salvo `.env`, que Git ignora).

### Activar el cron (recordatorios automáticos)

El scheduler de Laravel envía el correo de recordatorios **de lunes a viernes a las 8:00 (hora de
Lima)**. Solo necesita una tarea cron que lo despierte.

**Con el deploy desde GitHub no hay que hacer nada:** `deploy/cpanel.sh` agrega con `crontab`
una línea que ejecuta `schedule:run` cada 5 minutos, marcada con `# interkambio-seguimiento`, y no
toca las demás tareas cron de la cuenta. En `deploy.log` aparece `Cron: instalado` o
`Cron: ya instalado`; si dice `AVISO`, agregue la línea que indica a mano o pídasela al hosting.
Cada 5 minutos basta porque las tareas programadas están en horas exactas (08:00).

A mano, en cPanel → **Trabajos de cron** → *Agregar nuevo trabajo de cron*:

- Configuración común: **Una vez por minuto** (`* * * * *`)
- Comando:

  ```bash
  /usr/local/bin/php /home/cuenta/interkambio/artisan schedule:run >> /dev/null 2>&1
  ```

La ruta de PHP depende del hosting. Si `php -v` en la terminal no muestra 8.2 o superior, use la
ruta de la versión correcta, por ejemplo `/opt/cpanel/ea-php82/root/usr/bin/php`.

Para comprobarlo:

```bash
php artisan schedule:list                         # debe mostrar 0 8 * * 1-5 seguimiento:recordatorios --enviar
php artisan seguimiento:recordatorios --enviar    # envía ahora los correos del día
```

### Configuración del correo (SMTP)

En **desarrollo**, `.env.example` usa `MAIL_MAILER=log`: los correos se escriben en
`storage/logs/laravel.log` y no se envían.

En **producción**, cree en cPanel → *Cuentas de correo* una cuenta como
`seguimiento@interkambio.pe` y configure:

```dotenv
MAIL_MAILER=smtp
MAIL_HOST=mail.interkambio.pe
MAIL_PORT=465
MAIL_SCHEME=smtps            # 465 = SSL. Para el puerto 587 (STARTTLS) use MAIL_SCHEME=smtp
MAIL_USERNAME=seguimiento@interkambio.pe
MAIL_PASSWORD=la-contraseña-del-correo
MAIL_FROM_ADDRESS="seguimiento@interkambio.pe"
MAIL_FROM_NAME="Interkambio Seguimiento"
```

Los datos exactos (servidor y puerto) aparecen en cPanel → *Cuentas de correo* → *Connect Devices*.
Para que los correos no caigan en spam, verifique que SPF y DKIM estén activos en cPanel →
*Email Deliverability*. Después de cambiar `.env`, ejecute `php artisan config:cache`.

Cada responsable recibe un correo con sus vencidos, los de hoy, los próximos y los estancados.
Los prospectos sin responsable se envían a todos los administradores. Quien no tiene pendientes
no recibe correo.

---

## Integración con el formulario de interkambio.pe

El formulario «Contáctanos» del sitio (WordPress + Contact Form 7) puede enviar cada mensaje
al sistema. Del lado del sistema solo hay que activar un token:

```bash
php -r "echo bin2hex(random_bytes(24)), PHP_EOL;"   # genera un token aleatorio
```

Póngalo en `.env` como `FORMULARIO_WEB_TOKEN=...`, ejecute `php artisan config:cache` y entregue
al administrador del WordPress el token (por un canal privado) junto con
[docs/integracion-formulario.md](docs/integracion-formulario.md), que explica cómo conectarlo.
Mientras no haya token, la ruta responde 503 y el sistema funciona igual que siempre.

Qué hace con cada mensaje:

- **Persona nueva** (correo o teléfono no registrados): crea el prospecto con origen «Formulario
  web», estado Nuevo y seguimiento para mañana. El asunto y el mensaje van a las notas. Si no
  indica un servicio válido, usa el servicio por defecto y anota «Servicio por confirmar». El
  responsable se asigna **por turnos entre los vendedores**; si no hay vendedores, queda sin asignar.
- **Persona que ya existe**: registra el mensaje en su ficha como «Mensaje del cliente» (medio
  «Formulario web»). No cambia el estado y adelanta el seguimiento a mañana si estaba más lejos.
  Si la oportunidad está cerrada, no se reabre: solo queda registrado y se avisa.
- En ambos casos envía un **correo inmediato** al responsable y a los administradores.

Los mensajes del cliente no cuentan como contacto del equipo: no reinician los «días sin
contacto» ni sacan la oportunidad de estancadas.

## Comando de recordatorios

```bash
php artisan seguimiento:recordatorios                      # imprime el reporte del día
php artisan seguimiento:recordatorios --enviar             # además envía los correos
php artisan seguimiento:recordatorios --fecha=2026-12-10   # simula otra fecha
php artisan seguimiento:recordatorios --dias=7             # ventana de "próximos" de 7 días
```

## Plazos configurables

En [`config/seguimiento.php`](config/seguimiento.php):

| Clave | Por defecto | Significado |
|---|---|---|
| `dias_primer_contacto` | 1 | Primer seguimiento al registrar sin fecha (mañana) |
| `dias_seguimiento.contactado` | 3 | Tras un contacto, o al reabrir, en Contactado |
| `dias_seguimiento.cotizacion_enviada` | 2 | Ídem para Cotización enviada |
| `dias_seguimiento.negociacion` | 2 | Ídem para Negociación |
| `dias_seguimiento.nuevo` | 1 | Al reabrir en Nuevo |
| `dias_proximos` | 3 | Ventana de "próximos" (`SEGUIMIENTO_DIAS_PROXIMOS` en `.env`) |
| `dias_estancado` | 7 | Días sin contacto para marcar como estancada (`SEGUIMIENTO_DIAS_ESTANCADO`) |
| `whatsapp_mensaje` | «Hola :nombre, le saluda :usuario de Interkambio…» | Mensaje del botón de WhatsApp (marcadores `:nombre`, `:empresa`, `:servicio`, `:usuario`) |
| `whatsapp_codigo_pais` | 51 | Se antepone a los celulares de 9 dígitos. Los fijos no muestran el botón |
| `formulario_web.token` | (vacío) | Token de la integración con el formulario (`FORMULARIO_WEB_TOKEN`). Vacío = desactivada |
| `formulario_web.servicio_defecto` | `diseno_web` | Servicio cuando el formulario no indica uno válido (`FORMULARIO_WEB_SERVICIO`) |

---

## Rutas

Todas, salvo `/login` y `/api/formulario` (que usa token), requieren haber iniciado sesión.

| Método | Ruta | Pantalla o acción |
|---|---|---|
| GET / POST | `/login` | Entrar |
| POST | `/logout` | Salir |
| GET | `/` | Inicio: cifras y recordatorios |
| GET | `/prospectos` | Lista con búsqueda (`q`), grupos (`grupo`: `por_contactar`, `contactados`, `en_proceso`, `vencidos`, `ganados`, `perdidos`), filtros (`estado`, `servicio`, `responsable`, `origen`, `desde`, `hasta`), contactos y último contacto, y paginación. El CSV usa los mismos filtros |
| GET | `/prospectos/exportar` | Exportar CSV (respeta los filtros) |
| GET | `/prospectos/nuevo` | Formulario de nuevo prospecto |
| POST | `/prospectos` | Registrar prospecto |
| GET | `/prospectos/{id}` | Ficha del prospecto |
| GET | `/prospectos/{id}/editar` | Editar datos |
| PUT | `/prospectos/{id}` | Guardar datos |
| DELETE | `/prospectos/{id}` | Eliminar (solo admin) |
| POST | `/prospectos/{id}/contactos` | Registrar contacto |
| PATCH | `/prospectos/{id}/reprogramar` | Reprogramar seguimiento |
| PATCH | `/prospectos/{id}/perdido` | Marcar como perdido (motivo obligatorio) |
| PATCH | `/prospectos/{id}/reabrir` | Reabrir una oportunidad cerrada |
| GET | `/dashboard` | Dashboard: grupos, vendedores, origen, servicio, evolución mensual y tiempos |
| GET | `/embudo` | Redirige a `/dashboard` (el embudo está ahora en el Dashboard) |
| GET | `/usuarios` | Usuarios (solo admin) |
| GET / POST | `/usuarios/nuevo`, `/usuarios` | Crear usuario |
| GET / PUT | `/usuarios/{id}/editar`, `/usuarios/{id}` | Editar usuario |
| DELETE | `/usuarios/{id}` | Eliminar usuario (sus prospectos quedan sin responsable) |
| POST | `/api/formulario` | Recepción del formulario de interkambio.pe (token, sin sesión; máx. 30 por minuto) |
| GET | `/up` | Chequeo de salud de Laravel |

---

## Pruebas

```bash
php artisan test
```

Se ejecutan con SQLite en memoria (configurado en `phpunit.xml`), sin necesidad de MySQL.

Antes de desplegar conviene correrlas también contra MySQL, en una base **aparte** (las pruebas la
vacían en cada ejecución; nunca use la base real). Cree la base vacía `interkambio_seguimiento_test`
(utf8mb4) y ejecute, en Git Bash:

```bash
DB_CONNECTION=mysql DB_DATABASE=interkambio_seguimiento_test php artisan test
```

En PowerShell: `$env:DB_CONNECTION='mysql'; $env:DB_DATABASE='interkambio_seguimiento_test'; php artisan test`
(cierre la terminal después, para no dejar esas variables puestas). Usuario y contraseña se toman del `.env`.

| Archivo | Qué cubre |
|---|---|
| `tests/Unit/SeguimientoServiceTest.php` | Las 17 pruebas del prototipo con fecha fija 2026-12-02 |
| `tests/Unit/SeguimientoServiceExtraTest.php` | Reprogramar, reabrir, Perdido desde un contacto, edición con duplicados, usuario en el historial |
| `tests/Unit/EnumsYEsquemaTest.php` | Etiquetas de los enums, plazos y columnas de las tablas |
| `tests/Feature/AuthTest.php` | Login requerido, credenciales, cerrar sesión |
| `tests/Feature/ProspectoFlujoTest.php` | Registrar, validar, duplicado, contacto, ficha, reprogramar, perdido, reabrir, editar, CSV |
| `tests/Feature/PermisosTest.php` | Visibilidad y edición por rol, asignación, gestión de usuarios solo admin |
| `tests/Feature/UsuariosTest.php` | Alta, edición, baja de usuarios |
| `tests/Feature/RecordatoriosCommandTest.php` | Reporte, `--enviar` con `Mail::fake()`, correo y programación |
| `tests/Feature/SeederTest.php` | Datos de ejemplo |
| `tests/Feature/PantallasTest.php` | Todas las pantallas se muestran sin errores |
| `tests/Feature/WhatsappTest.php` | Formatos de teléfono, enlace wa.me y botón en la ficha |
| `tests/Feature/FormularioWebTest.php` | Token, campos de Contact Form 7, servicio, reparto por turnos, duplicados, avisos, codificación |

## Estructura

```
app/
  Enums/                 Servicio, Origen, Medio, Estado, Rol (con etiquetas en español)
  Services/              SeguimientoService (reglas de negocio), Recordatorio y DashboardService (métricas)
  Http/Controllers/      Inicio, Prospecto, Seguimiento, Dashboard, Usuario, Auth/Login
  Http/Requests/         Validación de cada formulario
  Policies/              ProspectoPolicy, UserPolicy
  Console/Commands/      RecordatoriosCommand (seguimiento:recordatorios)
  Mail/                  RecordatoriosDiarios
config/seguimiento.php   Plazos
database/migrations/     users (+rol), prospectos, contactos, historial_estados
database/seeders/        DatabaseSeeder y DatosDemo (port de seed.py)
resources/views/         Blade (Bootstrap por CDN) y correo markdown
routes/web.php           Rutas web · routes/console.php: programación del correo diario
docs/                    Diagramas Mermaid y modelo de datos
referencia/              Prototipo en Python (especificación de las reglas; no se usa en producción)
```

## Respaldo y mantenimiento

- **Respaldo**: copias de seguridad de cPanel o `mysqldump` periódico de la base. Toda la información está ahí.
- **Actualizar**: subir los cambios, `composer install --no-dev`, `php artisan migrate --force` y
  `php artisan config:cache && php artisan route:cache && php artisan view:cache`.
- **Agregar un servicio**: agregar un `case` en `app/Enums/Servicio.php`.
- **Seguridad**: HTTPS, `APP_DEBUG=false`, contraseñas propias (nunca las de demostración) y
  revisar periódicamente la lista de usuarios.
