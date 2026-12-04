# Subir VEZZA a Hostinger

## Opción recomendada: publicación automática con Git

El sitio se publica solo desde el repo `github.com/valentinomezzavilla/vezza`,
rama `main`. Cada `git push` actualiza `public_html`.

- **Configuración:** hPanel → Avanzado → **Git**. Repositorio
  `https://github.com/valentinomezzavilla/vezza.git`, rama `main`,
  directorio vacío (`public_html`). La **implementación automática** está
  activada con un webhook en GitHub (Settings → Webhooks).
- **Qué queda público:** Hostinger copia el repo entero, pero `.htaccess`
  bloquea `.git/`, `imgs/` y los `.md`.
- **Si cambiás CSS o JS:** igual tenés que subir el `?v=N` en `index.html`
  antes de hacer push.

## Opción manual: subir los archivos

## Qué subir

Subí estos archivos y carpetas a `public_html`:

```
public_html/
├── .htaccess
├── index.html
├── robots.txt
├── sitemap.xml
├── llms.txt
├── css/styles.css
├── js/main.js
└── assets/
    ├── icons/  (favicon.svg, favicon-32.png, apple-touch-icon.png)
    ├── img/    (og-image.png y las capturas de proyectos)
    └── video/  (vezza-shop-9x16, 4x5, 1x1 y 16x9: un .mp4 y un .jpg de póster por formato)
```

Los videos de la sección VEZZA Shop se arman desde `TIENDAS/` (que no se
publica, está en `.gitignore`): recomprimí el original y dejá la copia en
`assets/video/`. El navegador los guarda un año, así que si reemplazás uno,
subí el `?v=` del `src` y del `poster` del `<video>` y el `data-version` de `.shop__frame`, en la fila E-commerce de `index.html`.

**No subas** `imgs/`, que son las piezas originales de la marca y quedan solo
como referencia, ni este `DEPLOY.md`. Si lo subís por error, `.htaccess`
bloquea su acceso.

## Antes de subir

1. **Formulario → n8n:** ya está conectado al workflow
   *VEZZA · Formulario de contacto*
   (`https://n8n.vezzadev.com/webhook/vezza-contacto`, el n8n propio del VPS). Ese workflow valida
   los datos, guarda cada contacto en la tabla de datos `Contactos VEZZA` y te avisa por
   mail a `info@vezzadev.com` (enviado por SMTP de Hostinger). Tiene que quedar **activo** en n8n; si lo desactivás, el formulario
   muestra un error.

   Si algún día cambiás de automatización, esto es lo que tiene que cumplir:
   - Recibe un `POST` `application/x-www-form-urlencoded` con los campos
     `nombre`, `email`, `tipo`, `mensaje`, `origen` y `website`.
   - `website` es una trampa anti-spam. Si llega con texto, es un bot y hay que
     descartarlo.
   - Tiene que responder con un código 2xx. Cualquier otro código hace que la web
     muestre un error.
   - Tiene que permitir CORS desde `https://vezzadev.com`. En n8n es la opción
     *Allowed Origins* del nodo Webhook. Sin CORS, el navegador bloquea la
     respuesta y la persona ve un error aunque los datos hayan llegado.
2. **WhatsApp (opcional, más adelante):** el botón está comentado en
   `index.html`, dentro de Contacto. Descomentalo y reemplazá `[[NÚMERO]]`.

## Paso a paso en Hostinger

1. Entrá a hPanel → **Sitios web** → tu dominio → **Administrador de archivos**.
2. Abrí `public_html` y borrá el `default.php` o el `index.php` de ejemplo, si
   hay alguno.
3. Tocá **Subir** y subí los archivos y carpetas de la lista de arriba. Otra
   opción es comprimirlos en un `.zip`, subirlo y usar **Extraer**.
4. Revisá que `.htaccess` haya quedado dentro de `public_html`. Es un archivo
   oculto; si no lo ves, activá "Mostrar archivos ocultos".
5. En hPanel → **Seguridad → SSL**, verificá que el certificado esté activo.
   Suele venir incluido y gratis.
6. Abrí `https://vezzadev.com` y probá lo siguiente:
   - `http://` y `www.` redirigen a `https://vezzadev.com`.
   - Mandarte un mensaje de prueba desde el formulario muestra el mensaje de
     éxito y llega a tu automatización.
7. Opcional: en Google Search Console agregá el dominio y enviá
   `https://vezzadev.com/sitemap.xml`.

## Cuando hagas cambios

- Si editás `css/styles.css` o `js/main.js`, subí el número `?v=1` que aparece
  en `index.html` (`?v=2`, `?v=3`…). Si no lo hacés, los navegadores pueden
  seguir mostrando la versión vieja hasta un año.
- Si cambiás una imagen, subila con **otro nombre** (por ejemplo
  `og-image-2.png`) y actualizá la referencia, por el mismo motivo.
- Si cambia el dominio, buscá y reemplazá `https://vezzadev.com` en
  `index.html`, `sitemap.xml` y `robots.txt`.

## Panel admin (`/admin`)

El panel vive en el mismo repo y el mismo `public_html` que la landing. Es PHP
plano más MySQL: Hostinger lo ejecuta solo y el `git push` sigue siendo el único
paso de deploy. La landing no depende del panel. Si el panel falla, la landing
sigue funcionando igual.

### Setup único en Hostinger (antes del primer push con el panel)

1. **PHP:** en hPanel → Avanzado → Configuración de PHP, confirmá que la
   versión sea 8.1 o superior y que la extensión `fileinfo` esté activa.
2. **Base de datos:** en hPanel → Bases de datos → MySQL, creá una base y un
   usuario con una contraseña larga. Anotá el host (suele ser `localhost`), el
   nombre, el usuario y la contraseña.
3. **Esquema:** abrí phpMyAdmin en esa base → Importar → subí
   `db/migrations/001_inicial.sql` desde tu compu.
4. **Hash de tu contraseña:** en tu compu, desde PowerShell, corré
   `php scripts/hash-password.php` y copiá la línea `ADMIN_PASSWORD_HASH=...`.
5. **`.env` fuera de `public_html`:** en el Administrador de archivos subí un
   nivel desde `public_html` (a la carpeta que la contiene) y creá un archivo
   `.env`:

   ```dotenv
   APP_ENV=production
   ADMIN_USERNAME=tu-usuario
   ADMIN_PASSWORD_HASH=$2y$12$...
   DB_HOST=localhost
   DB_NAME=u123456_vezza
   DB_USER=u123456_vezza
   DB_PASS=la-contraseña-de-la-base
   UPLOADS_DIR=
   SESSIONS_DIR=
   ```

   `APP_ENV=production` es obligatorio: activa la cookie `Secure`. En
   `ADMIN_PASSWORD_HASH` pegá el hash que generaste. No agregues comentarios
   con `#` al final de una línea: pasarían a formar parte del valor.
6. **Carpetas privadas:** en ese mismo nivel creá `vezza_uploads/comprobantes/`
   (comprobantes) y `vezza_sessions/` (sesiones del panel, para que no te
   desloguee la limpieza del hosting). El panel las crea solo si tiene
   permisos, pero conviene dejarlas hechas.

### Deploys siguientes

- `git push` a `main`, igual que siempre.
- Si el push trae un archivo nuevo en `db/migrations/`, entrá a
  `https://vezzadev.com/admin/migraciones` y tocá **Aplicar migraciones**.
- Si cambiaste `admin/assets/*.css` o `*.js`, subí `PANEL_ASSET_V` en
  `admin/includes/layout.php` antes de hacer push.

### Qué nunca se sube

`composer.json` existe solo para correr los tests en tu compu. Si el deploy
por Git de Hostinger ejecuta `composer install` por su cuenta, funciona con
PHP 8.1 o superior y lo que instala en `vendor/` queda bloqueado al público.
Después del primer deploy revisá que la landing se haya actualizado.

`.env`, `.env.testing` y `vendor/` están en `.gitignore`. `.htaccess` además
responde 404 en `/.env*`, `/db/`, `/scripts/`, `/tests/`, `/vendor/` y
`/admin/includes/`, y 403 en `/docs/` y en los `.md`.

### Verificación después de cada deploy

```bash
scripts/verificar-panel.sh https://vezzadev.com
scripts/verificar-landing.sh https://vezzadev.com despues.txt
diff antes.txt despues.txt   # no tiene que haber diferencias
```

### Si algo sale mal

- **Panel con error 500:** revisá que `.env` exista un nivel arriba de
  `public_html` y que los datos de la base sean correctos. El detalle queda en
  el log de errores de PHP (hPanel → Avanzado → Logs de errores).
- **Te olvidaste la contraseña:** generá un hash nuevo con
  `php scripts/hash-password.php` y reemplazá `ADMIN_PASSWORD_HASH` en `.env`.
- **Te bloqueaste por intentos:** esperá 15 minutos o, en phpMyAdmin, corré
  `DELETE FROM login_intentos;`.
- **Volver atrás:** hacé `git revert` del commit que rompió algo y después
  `git push`. La landing no se ve afectada.

### Correr el panel en tu compu

1. XAMPP (PHP 8.2) está instalado en `C:\xampp` con un virtual host en el
   puerto 8080 que apunta a esta carpeta. Arrancá Apache y MySQL desde el
   XAMPP Control Panel.
2. `.env` local ya existe (base `vezza_admin`). Para usar tu propia
   contraseña, generá el hash con `php scripts/hash-password.php` y
   reemplazalo en `.env`.
3. Si hay migraciones nuevas: `php db/migrate.php`. Después abrí
   http://localhost:8080/admin.
4. Tests: `php vendor/bin/phpunit`. Usan la base `vezza_admin_test`, definida
   en `.env.testing`.

## Portal de clientes (`/clientes`)

Vive en el mismo repo y el mismo `public_html`. Es PHP plano más la misma base MySQL del panel. El `git push` sigue siendo el único paso de deploy.

### Primer deploy del portal

1. **Aplicá la migración `002_portal` ANTES del push.** El login del admin ahora consulta la columna `login_intentos.ambito`, que crea esa migración: si publicás el código antes, el login de `/admin-login` da un error 500 hasta que la apliques. Como `/admin/migraciones` pide estar logueado, si se te vence la sesión quedás afuera. La forma segura es importar `db/migrations/002_portal.sql` en phpMyAdmin (hPanel → Bases de datos → phpMyAdmin → Importar), igual que hiciste con la 001. La migración es aditiva: el código viejo sigue funcionando con el esquema nuevo. Si ya publicaste y tenés la sesión del admin abierta, podés aplicarla desde `https://vezzadev.com/admin/migraciones` → **Aplicar migraciones**.
2. Agregá al `.env` (un nivel arriba de `public_html`):

   ```dotenv
   PORTAL_URL=https://vezzadev.com
   MAIL_WEBHOOK_URL=https://n8n.vezzadev.com/webhook/vezza-portal-mail
   MAIL_WEBHOOK_SECRET=un-secreto-largo-y-aleatorio
   ```

   El secreto tiene que ser el mismo que usa el workflow de n8n "VEZZA · Mails del portal" (credencial *Portal VEZZA · Secreto del webhook de mails*, header `X-Webhook-Secret`). Ese workflow cubre las plantillas `invitacion`, `recuperacion`, `pago_confirmado`, `debito_rechazado`, `precio_cambiado`, `suscripcion_cancelada`, `monitor_alerta` y `pago_recibido` (el aviso a vos cuando un cliente paga por Mercado Pago o informa una transferencia: se activa con `PAGOS_ALERTA_EMAIL=info@vezzadev.com` en el `.env`); si el portal empieza a mandar otra, hay que agregarla en el nodo *Validar y armar mail* (rechaza con 400 las que no conoce). Sin `MAIL_WEBHOOK_URL` el portal funciona igual, pero los mails no salen: desde la ficha del cliente copiás el link de invitación y lo mandás por WhatsApp o Instagram.
3. Corré `scripts/verificar-portal.sh https://vezzadev.com` y confirmá `Todo OK`.

### Cómo dar acceso a un cliente

En el admin, abrí la ficha del cliente → **Acceso al portal** → **Invitar al portal**. El cliente recibe un mail con un link que vale 72 horas para elegir su contraseña (mínimo 6 caracteres). Si el mail no llega, copiá el link que muestra el panel. Desde ahí también podés mandar una invitación nueva o desactivar el acceso.

### Si un cliente se olvida la contraseña

Puede pedir un link en `/clientes/recuperar` (vale 2 horas). Si no le llega, mandale una invitación nueva desde su ficha.

## Monitor de servicios (`/admin/monitor`)

Vigila desde afuera, sin instalar nada en el VPS: cada servicio se chequea desde el panel por **Web** (HTTP/HTTPS, con código esperado opcional), **Puerto TCP** o **Certificado SSL** (avisa cuando faltan menos días que el umbral). Un servicio pasa a "caído" recién después de N fallos seguidos (por defecto 2) y vuelve a "operativo" con el primer chequeo bueno; cada cambio queda en el historial y dispara un mail. No ve CPU, RAM ni disco del VPS: para eso haría falta un agente dentro del servidor.

Los destinos tienen que ser públicos: el panel rechaza dominios que resuelvan a IP privadas o reservadas (127.x, 10.x, 192.168.x, 169.254.x…), para que no se pueda usar para golpear servicios internos del hosting.

### Primer deploy

1. **Aplicá la migración `003_monitor`.** Es aditiva. Desde `https://vezzadev.com/admin/migraciones` → **Aplicar migraciones**, o importando `db/migrations/003_monitor.sql` en phpMyAdmin.
2. **Cron en hPanel** (Avanzado → Cron Jobs), cada minuto. El intervalo de cada servicio lo decide el panel; el cron solo corre los que ya les toca:

   ```
   * * * * *  /usr/bin/php /home/uXXXXXXX/domains/vezzadev.com/public_html/scripts/monitor-run.php
   ```

   Ajustá la ruta a la de tu hosting. `/scripts/` está bloqueado por `.htaccess` y el script se niega a correr desde la web, así que solo lo ejecuta el cron. Si no programás el cron, el botón **Chequear ahora** del panel hace lo mismo a mano.
3. **Alertas por mail (opcional).** Agregá al `.env`, junto a las demás variables:

   ```dotenv
   MONITOR_ALERTA_EMAIL=info@vezzadev.com
   ```

   Usa el mismo webhook de n8n que los mails del portal (`MAIL_WEBHOOK_URL` y `MAIL_WEBHOOK_SECRET`). El workflow "VEZZA · Mails del portal" ya acepta la plantilla `monitor_alerta` (usa `datos.asunto` como asunto y el botón siempre lleva a `/admin/monitor`). Le llega este JSON:

   ```json
   {
     "plantilla": "monitor_alerta",
     "destino": "info@vezzadev.com",
     "datos": {
       "evento": "caida | recuperacion",
       "asunto": "[CAÍDO] Nombre del servicio",
       "servicio": "...", "grupo": "...", "tipo": "http | tcp | ssl",
       "destino": "https://... o host:puerto",
       "detalle": "HTTP 502",
       "cuando": "2026-10-07 19:34:12",
       "duracion": "2 h 5 min (solo en recuperación)",
       "panel": "https://vezzadev.com/admin/monitor"
     }
   }
   ```

   Sin `MONITOR_ALERTA_EMAIL` no se manda nada, y si el mail falla el chequeo sigue igual (el evento queda sin marcar como notificado).
4. Corré `scripts/verificar-monitor.sh https://vezzadev.com` y confirmá `Todo OK`.

### Cómo se usa

En `/admin/monitor`, **+ Servicio** y elegí qué chequear. Con el campo **Grupo** (por ejemplo "VPS Hostinger") se agrupan los servicios del mismo servidor. Los chequeos de los últimos 30 días se guardan para calcular la disponibilidad de las últimas 24 h; los más viejos se borran solos.

## Cobro de suscripciones (Mercado Pago)

Cada cliente puede pagar su suscripción mensual por **débito automático de Mercado Pago** (Mercado Pago cobra solo cada mes) o por transferencia, que se registra a mano con **Registrar pago**. No hay cron ni links de pago: el sistema solo escucha los avisos de Mercado Pago, y el estado de cada suscripción (al día, por vencer, vencido) se calcula desde su "pago hasta". Todo vive en el admin: ficha del cliente → **Suscripción**, **Cobros → Suscripciones mensuales** y **Planes** (`/admin/planes`). La landing y el portal no cambian.

### Primer deploy

1. **Hacé una copia de la base** (phpMyAdmin → Exportar) y aplicá la migración `003_pagos`. Es aditiva (el código viejo sigue andando con el esquema nuevo), pero MySQL no la deshace si falla a la mitad: en ese caso se restaura la copia, no se vuelve a correr. Hay dos formas: (a) importar `db/migrations/003_pagos.sql` en phpMyAdmin **antes** del push; o (b) hacer el push y aplicarla enseguida desde `https://vezzadev.com/admin/migraciones` → **Aplicar migraciones** (el archivo viaja con el código, así que por ahí solo se puede después). Esa pantalla aplica en orden todas las pendientes: `003_monitor` y después `003_pagos`. Entre el push y la migración, la sección **Suscripción** de la ficha y la pestaña **Suscripciones mensuales** muestran un error; el resto del admin sigue andando.
2. **Mercado Pago.** En [Mercado Pago Developers](https://www.mercadopago.com.ar/developers/panel/app) creá una **aplicación propia de VEZZA**, distinta de la de vezzashop: una aplicación tiene una sola URL de webhook por modo (prueba y producción), así que no se puede compartir. *(A confirmar con Mercado Pago.)* En **Webhooks → Configurar notificaciones** cargá `https://vezzadev.com/api/mp-webhook` con los eventos **Planes y suscripciones** (`subscription_preapproval` y `subscription_authorized_payment`). Al guardar te da una **clave secreta**. Solo se aceptan avisos firmados: los IPN viejos sin firma devuelven 401.
3. Agregá al `.env` del servidor (un nivel arriba de `public_html`):

   ```dotenv
   # Credenciales → Access Token (de prueba primero, de producción después)
   MP_ACCESS_TOKEN=APP_USR-...
   # La clave secreta del paso 2
   MP_WEBHOOK_SECRET=...
   ```

   Cada valor va solo en su línea: el `.env` no admite comentarios al final de una línea (un `# ...` después del valor pasaría a ser parte del valor y la firma nunca validaría).

   Sin `MP_ACCESS_TOKEN` el débito automático no se ofrece en el admin; registrar pagos a mano sigue funcionando.
4. **Mails.** Los dos avisos (cambio de precio y baja) los manda el workflow "VEZZA · Mails del portal", que ya acepta `precio_cambiado` y `suscripcion_cancelada`: no hay que importar nada. Si algún día armás otro n8n, ver `docs/n8n/README.md`. Sin el workflow la app funciona igual: cada acción avisa en pantalla si el mail no salió.
5. **No hay Cron Job que configurar.**
6. Corré `scripts/verificar-panel.sh https://vezzadev.com` y confirmá `Todo OK`.

### Antes de cobrarle a un cliente real

Esto lo hacés vos, con tus credenciales de Mercado Pago; el código se probó con un Mercado Pago de mentira.

1. Con credenciales y usuarios de **prueba** de Mercado Pago: creá una suscripción en ARS, **Pasar a débito**, copiá el link de alta, autorizalo con la tarjeta de prueba y comprobá que la suscripción pasa a **débito**, que llega el cobro y que el "pago hasta" avanza un mes.
2. Probá un pago rechazado y una baja hecha desde la cuenta de Mercado Pago: la suscripción tiene que volver a **transferencia** (sigue activa) y el cliente recibe el mail `suscripcion_cancelada` con `motivo` `debito`.
3. Confirmá lo que no se pudo verificar contra la documentación (la referencia y el SDK oficial ya confirmaron los campos y las respuestas; todo vive en `admin/includes/mercadopago.php` y `admin/includes/repos/pagos_mp.php`):
   - que cancelar con `cancelled` funcione (la app acepta `cancelled` y `canceled` al leer);
   - el valor para reactivar una suscripción pausada (`authorized`);
   - que `PUT /preapproval` acepte cambiar el monto, también en una suscripción todavía pendiente de autorización;
   - que `start_date` en el futuro difiera de verdad el primer cobro;
   - que un aviso real de suscripción pase la verificación de firma (la fórmula es la de la guía de webhooks);
   - que cambiar el día de vencimiento de un débito vivo funcione (`billing_day` está documentado solo para planes);
   - que los pagos de un débito traigan la `external_reference` `susc-{id}` (de eso depende **Sincronizar**) y dónde viene el id de su suscripción.
4. Hacé un **pago real de bajo monto** (por ejemplo `$100`) con una suscripción propia y comprobá que se refleja; recién entonces cargale el débito a un cliente real. Revisá el admin a 360 px de ancho en un celular.

### Si algo no se refleja

Abrí la ficha del cliente → **Suscripción** → **Sincronizar con Mercado Pago**: lee el estado del débito y registra los pagos aprobados que falten, por el mismo camino que el webhook (no duplica nada). Los avisos de pagos que no se pudieron asignar a ninguna suscripción quedan en la tabla `mp_notificaciones` con `sin_cobro = 1` y el motivo en `error`.

## Sistemas de los clientes ("Acceder a VEZZA")

Cada sistema que le hiciste a un cliente puede mostrarle, en su menú, el módulo **Acceder a VEZZA**: el estado de su cuenta con VEZZA (plan, monto, "pago hasta", pendientes y últimos pagos). El cliente entra con el usuario y la clave de su propio sistema; el servidor del sistema le pide los datos a `https://vezzadev.com/api/sistema-cuenta` con un token propio, que nunca llega al navegador. Es solo informativo: no corta nada por falta de pago.

### Primer deploy

1. Aplicá la migración `004_sistemas` desde `https://vezzadev.com/admin/migraciones` → **Aplicar migraciones** (o importando `db/migrations/004_sistemas.sql` en phpMyAdmin). Es aditiva: solo crea la tabla `sistemas`.
2. No hay variables nuevas en el `.env` de VEZZA.

### Conectar un sistema

1. En la ficha del cliente → **Sistemas** → **+ Conectar sistema**: nombre, repo de GitHub y URL.
2. Copiá las dos líneas que aparecen (`VEZZA_URL` y `VEZZA_TOKEN`) y pegalas en el `.env` del servidor del sistema. El token se muestra una sola vez: si lo perdés, **Generar token nuevo** (el anterior deja de funcionar).
3. Reiniciá el sistema y entrá a **Acceder a VEZZA** con un usuario dueño. En la ficha del cliente, el sistema pasa a mostrar su **Último contacto**; si dice "Nunca se conectó", el sistema todavía no consultó (revisá las dos variables).

## Vencimiento fijo de las suscripciones

Cada suscripción vence un día fijo de cada mes (del 1 al 28). Su "próximo vencimiento" siempre cae ese día y cada pago lo corre un mes, aunque se pague tarde o antes. Lo que vence el 10 de diciembre cubre diciembre.

1. **Hacé una copia de la base** y aplicá la migración `005_vencimiento_fijo` desde `/admin/migraciones`. Las suscripciones que ya existen pasan a vencer **el 5** y su próximo vencimiento pasa al primer 5 igual o posterior a la fecha que tenían (por ejemplo, 1/12 → 5/12 y 20/12 → 5/1): nadie queda vencido por el cambio.
2. Revisá en **Cobros → Suscripciones mensuales** que las fechas hayan quedado como esperabas. Para otro día, **Editar** en la suscripción.
3. Las altas nuevas vencen, por defecto, el día de la fecha de inicio (del 29 al 31, el 28). Se puede elegir otro día en el formulario.
4. Con débito automático, el débito arranca en el próximo vencimiento (`start_date`) y Mercado Pago repite el cobro cada mes desde ese día. Cambiar el día de una suscripción con débito intenta cambiarlo también en Mercado Pago (`billing_day`, que su referencia documenta solo para planes: *probar en el sandbox*); si Mercado Pago no lo acepta, no se cambia nada y hay que pedir el débito de nuevo. Si el vencimiento ya pasó, el débito empieza apenas el cliente autoriza y ese día pasa a ser el de cobro.

## Comprobantes de pago

Cada pago registrado de una suscripción (a mano, por débito o, más adelante, desde el portal) emite un **comprobante de pago no válido como factura** con número correlativo (`0001-00000042`) y se lo manda al cliente por mail: a la casilla de su acceso al portal o, si no tiene, a la de su ficha. Lo que dice el comprobante queda fijo al emitirlo. Si borrás un pago o lo volvés a pendiente, su comprobante queda **anulado**; si lo corregís (monto, fecha, concepto o medio), se anula y sale uno nuevo.

1. Aplicá la migración `006_comprobantes_pago` desde `/admin/migraciones`.
2. Agregá al `.env` del servidor los datos que van en el encabezado del comprobante:

   ```dotenv
   COMPROBANTE_EMISOR_NOMBRE=VEZZA
   COMPROBANTE_EMISOR_CONTACTO=info@vezzadev.com · vezzadev.com
   COMPROBANTE_EMISOR_CUIT=        # opcional
   ```
3. El mail sale por el workflow "VEZZA · Mails del portal", que ya tiene la plantilla `comprobante_pago`. No hay que importar nada.
4. En la ficha del cliente: cada cobro pagado muestra su comprobante con **Ver comprobante** y **Reenviar comprobante**; los cobros pagados sin comprobante (sueltos o anteriores) tienen **Emitir comprobante**. La pestaña **Comprobantes** lista todos, también los anulados.

### El comprobante en PDF y la pestaña del portal

El cliente ve sus comprobantes en el portal, pestaña **Comprobantes** (`/clientes/comprobantes`), agrupados por año, con **Descargar PDF** y **Ver** en cada uno; los anulados no se muestran. Los últimos tres pagos también aparecen en **Mi cuenta**. El mismo PDF se baja desde el admin con **Descargar PDF** en la vista del comprobante.

El PDF es de una página A4 y se arma al pedirlo a partir de lo que quedó fijo al emitir el comprobante: no se guarda ningún archivo en el servidor, no hay nada que migrar ni configurar, y el mismo comprobante da siempre el mismo archivo. Un comprobante anulado sale con la marca **ANULADO**. El portal solo entrega los comprobantes del cliente que inició sesión.

### Copia de los comprobantes en los sistemas

Cada sistema conectado guarda una copia de los comprobantes de su cliente en su propia base: los pide a `/api/sistema-comprobantes` al arrancar, cada 6 horas y cada vez que alguien abre **Acceder a VEZZA**, y ahí aparecen en **Comprobantes de pago** (se imprimen o se guardan como PDF). Aplicá la migración `007_sistemas_comprobantes`. En la ficha del cliente, cada sistema muestra **Comprobantes al día** o cuántos le faltan copiar.

## Pagar desde el portal

### Con Mercado Pago (tarjeta, dinero en cuenta o efectivo)

En el portal, cada suscripción activa en pesos tiene **Pagar $X con Mercado Pago**: crea un pago único (Checkout Pro) por el monto de la suscripción y lleva al cliente a Mercado Pago. El pago se registra solo cuando Mercado Pago avisa que se aprobó (un pago en efectivo, cuando se acredita) y sale su comprobante.

1. Aplicá la migración `008_pagos_portal`.
2. En la aplicación de Mercado Pago de VEZZA, en **Webhooks**, sumá el evento **Pagos** (`payment`) a la misma URL `https://vezzadev.com/api/mp-webhook`.
3. Los campos de la preferencia y del pago están confirmados contra la referencia de Mercado Pago. *A confirmar con credenciales de prueba* (todo vive en `mp_crear_preferencia` y `mp_procesar_pago_portal`): que un pago en efectivo mande un segundo aviso al aprobarse y que su `payment_type_id` sea `ticket`.
4. Probá con un usuario de prueba: pagar con tarjeta, pagar en efectivo, y que en los dos casos el vencimiento avance un mes y llegue el comprobante.

### Por transferencia

En el portal, **Pagar por transferencia** muestra los datos de tu cuenta y un formulario para que el cliente avise que transfirió (fecha, monto y comprobante). Un aviso no es un pago: aparece en **Cobros** y en la ficha del cliente, en **Transferencias informadas**, con **Confirmar** (registra el pago con la fecha y el monto informados, deja el archivo como comprobante del cobro y manda el comprobante de pago) o **Rechazar** (pide un motivo y se lo manda al cliente por mail, plantilla `pago_rechazado`, ya cargada en n8n).

1. Aplicá la migración `009_pagos_informados`.
2. Agregá al `.env` los datos de la cuenta (sin CBU ni alias, el portal no ofrece transferencia):

   ```dotenv
   TRANSFERENCIA_TITULAR=Nombre del titular
   TRANSFERENCIA_BANCO=Banco o billetera
   TRANSFERENCIA_ALIAS=tu.alias
   TRANSFERENCIA_CBU=0000000000000000000000
   ```

### Débito automático desde el portal

Si Mercado Pago está configurado, cada suscripción mensual en pesos sin débito tiene **Activar débito automático** en el portal: hace lo mismo que **Pasar a débito** del admin (cobra el día de vencimiento, desde el próximo) y lleva al cliente a autorizarlo en Mercado Pago. Mientras no lo autorice, el portal le muestra **Terminar de autorizar el débito**. La pausa y la baja siguen siendo tuyas, desde el admin.

### Botón "Pagar en el portal" en los sistemas

`/api/sistema-cuenta` devuelve el link al portal y el día de vencimiento. En pesca, cada suscripción activa sin débito muestra **Pagar en el portal de VEZZA**: el sistema nunca cobra por sí mismo.

### Acceso automático del sistema al portal

El botón **Pagar en el portal** de un sistema puede dejar al cliente adentro del portal sin pedirle la contraseña: el servidor del sistema hace `POST https://vezzadev.com/api/sistema-acceso` con su token (`Authorization: Bearer`) y recibe un link de un solo uso, que vale **10 minutos**, para mandar el navegador (con un 303, o con una página `meta refresh` si el sistema usa `helmet`, como pesca). El link abre la sesión del portal del cliente dueño del sistema. El cliente **no necesita cuenta ni contraseña del portal**: alcanza con estar identificado en su sistema (si su acceso está desactivado a mano en su ficha, recibe el link común a `/clientes` y ve el login). Si el pedido falla, el sistema tiene que mandar igual a `{VEZZA_URL}/clientes`.

1. Aplicá la migración `010_acceso_desde_sistema` desde `/admin/migraciones` **apenas hagas el push**: crear un sistema o **Generar token nuevo** usan la tabla nueva y dan error hasta que la apliques. No hay variables nuevas.
2. Probalo con el token de un sistema (lo copiás al conectarlo o con **Generar token nuevo**):

   ```bash
   curl -s -X POST -H "Authorization: Bearer vz_..." https://vezzadev.com/api/sistema-acceso
   ```

   Devuelve `{"data":{"url":"https://vezzadev.com/clientes/entrar?t=..."}}`. Abrí esa url en el navegador: tiene que llevarte a `/clientes` ya adentro, sin pasar por el login y aunque ese cliente no tenga cuenta del portal (si caés en el login, la cookie `SameSite=Strict` no viajó: ver `clientes/entrar.php`). Una segunda vez muestra "Este acceso venció".
3. **Generar token nuevo** en la ficha del cliente corta también los links que ese sistema ya pidió y no se usaron, y las sesiones del portal que ya estaban abiertas desde ese sistema. Cada acceso queda en la tabla `accesos_sistema` (cuándo, de qué sistema y desde qué IP se usó) durante 30 días.
4. Más de 10 pedidos por minuto de un mismo sistema dan 429.
5. En cada sistema, el botón pasa a ser un formulario `POST` a una ruta propia que hace el pedido. Ejemplo y detalles: `docs/superpowers/specs/2026-12-03-acceso-desde-el-sistema-design.md` §5.
