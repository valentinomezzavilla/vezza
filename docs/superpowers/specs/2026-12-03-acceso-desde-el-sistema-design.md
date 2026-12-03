# Acceso automático del sistema al portal — Diseño

Fecha: 2026-12-03. Estado: aprobado por el usuario (con el link a 10 minutos).

Se apoya en `2026-11-26-vencimiento-fijo-y-pagos-portal-design.md` (el botón "Pagar en el portal" de los sistemas) y en el token por sistema de `004_sistemas`.

## 1. Intención

Hoy el cliente tiene **dos credenciales**: su usuario del sistema (pesca, suelosur…) y su email y contraseña del portal. "Pagar en el portal" era un link común a `/clientes`, así que caía en el login. Con este diseño, **la credencial es la del sistema y nada más**: quien ya entró a su sistema toca **Pagar en el portal** y aparece adentro del portal, sin cuenta ni contraseña propia del portal. (El login con email y contraseña sigue existiendo para quien ya lo tenga, pero ya no hace falta.)

## 2. Decisiones

| Tema | Decisión |
|---|---|
| Cómo se prueba quién es | El **servidor del sistema** le pide a VEZZA un link de un solo uso con su token (el mismo de `/api/sistema-cuenta`). El navegador nunca ve el token del sistema. |
| Vigencia del link | **10 minutos** y **un solo uso**: el primer ingreso lo gasta, aunque queden minutos. |
| Quién entra | El usuario del portal del **cliente dueño del sistema**. Un sistema solo abre la sesión de su propio cliente. |
| Cuenta del portal | **No hace falta.** No se crea ninguna cuenta ni se elige ninguna contraseña: la sesión se abre con el cliente dueño del sistema. Lo único que la frena es **Desactivar acceso** en la ficha del cliente (§4). |
| A dónde llega | Siempre a `/clientes` (la cuenta con sus botones de pago). |
| Quién ve el botón | Lo decide el sistema: el mismo usuario dueño que ya ve "Acceder a VEZZA". |

## 3. Flujo

1. El dueño toca **Pagar en el portal** en su sistema: un `POST` al propio sistema (con el CSRF del sistema, no un link: así nada ajeno puede disparar la creación del link).
2. El servidor del sistema llama `POST {VEZZA_URL}/api/sistema-acceso` con `Authorization: Bearer {VEZZA_TOKEN}`.
3. VEZZA responde `{"data": {"url": "https://vezzadev.com/clientes/entrar?t=<64 hex>"}}`.
4. El sistema lleva el navegador a esa `url`. Con un 303 alcanza, salvo que el sistema mande `Content-Security-Policy: form-action 'self'` (es el valor por defecto de `helmet`, que usa pesca): Chrome no deja que un formulario termine en otro dominio por un redireccionamiento. En ese caso responde una página con `<meta http-equiv="refresh" content="0;url=…">`, como hace pesca.
5. `GET /clientes/entrar?t=…` consume el token, abre la sesión del portal y manda a `/clientes`.

Si el paso 2 falla (VEZZA no responde, 401, 429), el sistema redirige a `{VEZZA_URL}/clientes`: el cliente cae en el login, que es lo que pasa hoy. **Un fallo nunca deja al cliente sin poder pagar.**

## 4. En VEZZA

### Tabla `accesos_sistema` (migración `010_acceso_desde_sistema`, aditiva)
`id`, `sistema_id` (FK, `ON DELETE CASCADE`), `token_hash CHAR(64)` único (sha256: el token en claro nunca se guarda), `creado_en`, `expira_en`, `usado_en` NULL, `ip_uso` NULL. Sirve de un solo uso, de límite de pedidos y de rastro de quién entró y cuándo. Al crear uno se borran los de más de 30 días.

### `POST /api/sistema-acceso`
- Archivo `api/sistema-acceso.php` → `sistema_api_run('acceso')`. Reusa la autenticación por token, el 401 sin explicar y el registro de último contacto. Solo cambia el método esperado: `POST` para `acceso` y `GET` para el resto.
- Siempre crea la fila y devuelve la `url` con el token, **salvo que el acceso del cliente esté desactivado a mano** (**Desactivar acceso** en su ficha): ahí devuelve `portal_url('/clientes')` sin crear nada y el cliente ve el login.
- Límite: 10 pedidos por minuto por sistema (cuenta las filas de `accesos_sistema`); el 11.º da **429**.

### `GET /clientes/entrar?t=…` (archivo nuevo `clientes/entrar.php`, más su línea en `.htaccess`)
1. El token tiene que ser 64 hex. Se consume con un solo `UPDATE accesos_sistema SET usado_en = NOW(), ip_uso = ? WHERE token_hash = ? AND usado_en IS NULL AND expira_en > NOW()`: si no cambia exactamente una fila (vencido, ya usado, inventado), muestra "Este acceso venció" con el botón a `/clientes/login` (410). Mismo atómico que `cliente_token_consumir`.
2. Busca el sistema que pidió el link y verifica de nuevo que el acceso del cliente no se haya desactivado mientras tanto.
3. Abre la sesión del portal **sin cuenta ni contraseña**: `cliente_sesion_abrir_desde_sistema` guarda en `$_SESSION['cliente']` el `sistema_id` y una huella del token de ese sistema (regenera el id, borra el CSRF, `last_activity`). `cliente_actual()` vuelve a leer en cada pedido que el sistema siga existiendo con ese mismo token y que el acceso del cliente no esté desactivado, y devuelve `usuario_id` en `null`. El login con email y contraseña (`cliente_sesion_abrir`) comparte con esta función solo el armado de la sesión (`cliente_sesion_iniciar`).
4. Responde **200 con la cabecera `Refresh: 0; url=/clientes`** y un link "Continuar", más `Cache-Control: no-store` y `Referrer-Policy: no-referrer`. No es un 303 a propósito: la cookie del portal es `SameSite=Strict`, y un navegador puede tratar un redireccionamiento que empezó en otro sitio como pedido ajeno y no mandarla, dejando al cliente en el login. Con `Refresh` la segunda navegación nace en vezzadev.com. *A confirmar en Chrome y Safari: si un 303 directo ya funciona, se quita la página intermedia.*

El token queda en los logs de acceso del servidor, pero ahí ya está usado (el sistema redirige al instante) o, si nadie lo usó, vence a los 10 minutos.

## 5. En cada sistema

El módulo "Acceder a VEZZA" cambia el link **Pagar en el portal de VEZZA** por un formulario `POST` a una ruta propia. Ejemplo para un sistema Node/Express (adaptar al de cada cliente; la versión real de pesca está en `server/src/modules/vezza/vezza.routes.js` y responde la página con `meta refresh` en vez del 303, por el `helmet`):

```js
// Solo el dueño, con el CSRF del sistema. Cualquier fallo cae en el login del portal, que es lo que pasa hoy.
app.post('/vezza/pagar', requireOwner, csrfCheck, async (req, res) => {
  const fallback = `${process.env.VEZZA_URL}/clientes`;
  try {
    const r = await fetch(`${process.env.VEZZA_URL}/api/sistema-acceso`, {
      method: 'POST',
      headers: { Authorization: `Bearer ${process.env.VEZZA_TOKEN}` },
      signal: AbortSignal.timeout(5000),
    });
    if (!r.ok) return res.redirect(303, fallback);
    res.redirect(303, (await r.json()).data.url);
  } catch {
    res.redirect(303, fallback);
  }
});
```

No hay variables nuevas: usa `VEZZA_URL` y `VEZZA_TOKEN`. Los sistemas que no se actualicen siguen con el link común y no se rompe nada.

## 6. Qué cambia en la seguridad

- **El token del sistema ahora vale más.** Antes, quien lo robaba solo leía la cuenta. Ahora también puede abrir una sesión del portal de ese cliente. Lo que puede hacer ahí: ver su cuenta, pagar (la plata entra a VEZZA), activar el débito (el cliente igual tiene que autorizarlo en Mercado Pago con su tarjeta) y avisar transferencias (máximo 5 por día, y las confirmás vos). El portal **no tiene** cambio de contraseña ni de mail, así que no puede quedarse con la cuenta. Regla para el futuro: si el portal suma esas acciones, tienen que pedir la contraseña actual.
- Si se filtra un token, se corta con **Generar token nuevo** (ya existe): además del token, vence los links que ese sistema pidió y todavía no se usaron. Lo que pasó se ve en `accesos_sistema`.
- La sesión dura lo mismo que una de login (7 días) y se corta si se genera un token nuevo para ese sistema, si se borra el sistema o si se desactiva el acceso del cliente. **Desactivar acceso** solo se puede aplicar a un cliente que ya tenga una cuenta del portal (invitado o activo): para uno que solo entra por su sistema, el corte es **Generar token nuevo** o desconectar el sistema.

## 7. No objetivos

- Entrar directo a `vezzadev.com/clientes` escribiendo el usuario y la clave del sistema. Esa clave se escribe solo en el sistema: VEZZA nunca la ve. Quien llega por un mail de VEZZA entra al sistema y de ahí al portal.
- Entrar a una pantalla puntual del portal (por ejemplo, directo al pago de una suscripción).
- Entrar al portal sin pasar por el sistema.
- Que el cliente pague **dentro** del sistema.

## 8. Anti-objetivos (fallaría aunque funcione)

- Que un sistema abra la sesión de un cliente que no es el suyo.
- Que un link se pueda usar dos veces, o después de los 10 minutos.
- Que el token del sistema llegue al navegador.
- Que un fallo de VEZZA deje al cliente sin camino para pagar.
- Que abrir una sesión desde un sistema deje activa una cuenta desactivada.

## 9. Tests (`AccesoSistemaTest`)

- Pedido: token válido → `url` con 64 hex y una fila con solo el hash; `expira_en` a 10 minutos; `GET` → 405; token inválido o ausente → 401; el 11.º pedido del minuto → 429, y otro sistema no se ve afectado.
- Sin cuenta del portal, o con una invitación sin activar → igual crea el link. Con el acceso desactivado → `url` de `/clientes` y ninguna fila.
- Consumo: devuelve el sistema que pidió el link; la segunda vez falla; con `expira_en` en el pasado falla; desactivar el acceso entre el pedido y el uso lo rechaza.
- Sesión: el cliente entra **sin ninguna cuenta del portal** y no se crea ninguna; un sistema nunca abre la sesión de otro cliente; se corta al generar un token nuevo, al borrar el sistema y al desactivar el acceso; regenera el id de sesión y borra el CSRF; el login con email y contraseña sigue andando.
- Generar un token nuevo corta el viejo y los links pendientes que había pedido.
- Refactor: los tests de `AuthClienteTest` siguen pasando sin cambios.

## 10. Etapas

1. **VEZZA:** migración 010, `cliente_sesion_abrir`, `sistema_api_run('acceso')`, `entrar.php`, `.htaccess`, tests, y una línea en `DEPLOY.md`. Se publica sola: ningún sistema la usa todavía.
2. **Probar con un token propio:** pedir el link con `curl -X POST`, abrirlo en el navegador y confirmar que no cae en el login (esto resuelve el *a confirmar* de `Refresh` y `SameSite`).
3. **Pesca:** la ruta `/vezza/pagar` y el botón como formulario. Después, el resto de los sistemas al agregarles el módulo.
