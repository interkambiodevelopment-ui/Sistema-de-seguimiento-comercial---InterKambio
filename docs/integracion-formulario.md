# Integración del formulario de contacto de interkambio.pe

**Para:** quien administra el sitio WordPress de interkambio.pe.
**Objetivo:** que cada mensaje del formulario «Contáctanos» llegue también al sistema de
seguimiento comercial, donde queda registrado como prospecto y se asigna a un vendedor.

El formulario seguirá funcionando igual que hoy: el visitante ve el mismo mensaje de
confirmación y el correo de notificación de siempre se sigue enviando. Esta integración
**solo agrega** un envío extra, de servidor a servidor.

---

## Lo que necesita

| Dato | Valor |
|---|---|
| URL | `https://seguimiento.interkambio.pe/api/formulario` (la dirección final la confirma el equipo del sistema) |
| Método | `POST` |
| Autenticación | Cabecera `Authorization: Bearer <TOKEN>` |
| Token | Se lo entrega el equipo del sistema **por un canal privado**. No lo publique ni lo ponga en JavaScript |
| Formato | `application/x-www-form-urlencoded` (lo normal en WordPress) o JSON |

## Campos

El sistema reconoce directamente los nombres del formulario por defecto de **Contact Form 7**,
así que no hace falta renombrar nada:

| Campo en Contact Form 7 | Obligatorio | Se guarda como |
|---|---|---|
| `your-name` | Sí | Nombre del prospecto |
| `your-email` | Sí, si no hay teléfono | Correo |
| `your-subject` | No | Notas («Asunto: …») |
| `your-message` | No | Notas («Mensaje: …») |

Si en el futuro se agregan campos al formulario, también se reconocen con estos nombres:

| Campo | Nombre en CF7 | Ejemplo de etiqueta CF7 |
|---|---|---|
| Teléfono | `your-phone` | `[tel your-phone placeholder "Tu teléfono / WhatsApp"]` |
| Empresa | `your-company` | `[text your-company placeholder "Tu empresa"]` |
| Servicio | `your-service` | `[select your-service "Diseño web" "Tienda virtual" "Catálogo con WhatsApp" "Aplicación web a medida" "Marketing digital" "Posicionamiento SEO" "Correos corporativos" "Soporte TI (presencial y remoto)" "Consultoría informática" "Configuración de firewall" "Cableado de red" "Auditoría de ciberseguridad" "Implementación de VPN"]` |

Para el servicio, use exactamente esas etiquetas (no importan mayúsculas ni tildes). Si el
formulario no envía un servicio, o envía otro, el prospecto se registra con un servicio por
defecto y la nota «Servicio por confirmar».

---

## Opción recomendada: un fragmento de código (sin plugins de pago)

### 1. Guarde el token en `wp-config.php`

Agregue esta línea antes de `/* That's all, stop editing! */`:

```php
define( 'INTERKAMBIO_SEGUIMIENTO_TOKEN', 'PEGUE-AQUÍ-EL-TOKEN' );
```

### 2. Agregue el fragmento

Use el plugin gratuito **Code Snippets** (*Plugins → Añadir nuevo → «Code Snippets»*) y cree un
fragmento PHP que se ejecute «en todas partes». También puede ir en el `functions.php` de un
**tema hijo**. No lo ponga en el tema `finix` directamente, porque se borraría al actualizarlo.

```php
<?php
/**
 * Envía cada solicitud del formulario de contacto al sistema de seguimiento comercial de Interkambio.
 * Se ejecuta después de que Contact Form 7 envió su correo (el envío de siempre no cambia).
 */
add_action( 'wpcf7_mail_sent', function ( $contact_form ) {
    // Si hay varios formularios y solo quiere enviar el de contacto, descomente y ponga su ID:
    // if ( (int) $contact_form->id() !== 123 ) { return; }

    $submission = WPCF7_Submission::get_instance();
    if ( ! $submission || ! defined( 'INTERKAMBIO_SEGUIMIENTO_TOKEN' ) ) {
        return;
    }
    $datos = $submission->get_posted_data();

    $campos = array( 'your-name', 'your-email', 'your-subject', 'your-message',
                     'your-phone', 'your-company', 'your-service' );
    $body = array();
    foreach ( $campos as $campo ) {
        if ( isset( $datos[ $campo ] ) && $datos[ $campo ] !== '' ) {
            $body[ $campo ] = $datos[ $campo ];
        }
    }

    wp_remote_post( 'https://seguimiento.interkambio.pe/api/formulario', array(
        'timeout'  => 5,
        'blocking' => false,   // no hace esperar al visitante
        'headers'  => array(
            'Authorization' => 'Bearer ' . INTERKAMBIO_SEGUIMIENTO_TOKEN,
            'Accept'        => 'application/json',
        ),
        'body'     => $body,
    ) );
} );
```

`wpcf7_mail_sent` solo se dispara cuando el mensaje pasó la validación y el reCAPTCHA del
formulario, así que el spam que ya bloquea Contact Form 7 no llega al sistema.

## Opción alternativa: plugin «CF7 to Webhook»

Si prefiere no tocar código, instale el plugin gratuito **CF7 to Webhook**. En la pestaña
*Webhook* del formulario, active la integración, ponga la URL de arriba y agregue la cabecera
`Authorization: Bearer <TOKEN>`. Con los nombres de campo por defecto no necesita más ajustes.

---

## Cómo comprobar que funciona

1. Envíe un mensaje de prueba desde el formulario de la web.
2. Pida al equipo del sistema que confirme que apareció en **Prospectos** con origen
   «Formulario web». También llega un correo «Nuevo prospecto desde la web».

Prueba directa, sin WordPress, desde una terminal:

```bash
curl -X POST https://seguimiento.interkambio.pe/api/formulario \
  -H "Authorization: Bearer <TOKEN>" \
  --data-urlencode "your-name=Prueba Integración" \
  --data-urlencode "your-email=prueba@ejemplo.pe" \
  --data-urlencode "your-subject=Prueba" \
  --data-urlencode "your-message=Mensaje de prueba"
```

## Respuestas del sistema

| Código | Significado |
|---|---|
| `201` `{"ok":true,"accion":"creado","prospecto_id":15}` | Prospecto nuevo registrado |
| `200` `{"ok":true,"accion":"mensaje_registrado","prospecto_id":9}` | La persona ya existía (mismo correo o teléfono): el mensaje quedó en su ficha |
| `401` | Falta el token o no es correcto |
| `422` | Datos no válidos (por ejemplo, sin nombre o con un correo mal escrito). La respuesta indica qué campo falla |
| `429` | Demasiados envíos en un minuto (límite: 30) |
| `503` | La integración está desactivada en el sistema (no hay token configurado) |

## Problemas frecuentes

- **No llega nada.** Cambie temporalmente `'blocking' => false` por `true` y agregue
  `error_log( print_r( $respuesta, true ) );` guardando el resultado de `wp_remote_post` en
  `$respuesta`, para ver el código de respuesta en el log de PHP del hosting.
- **401.** El token de `wp-config.php` no coincide con el del sistema. No deje espacios al copiarlo.
- **Si el sistema está caído**, el visitante no lo nota y el correo de Contact Form 7 se envía
  igual: ningún mensaje se pierde, solo habría que registrarlo a mano.
