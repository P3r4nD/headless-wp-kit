---
estado: aprobado
actualizado: 2026-12-13
---

# Plan 004 — Control de acceso al CMS

## 1. Alcance

Implementa la spec 004: una feature `access_control` con tres modos que cierra
la API REST y, opcionalmente, la web pública a las peticiones no autenticadas,
sin capa HTTP y sin listas de IP.

No incluye límite de intentos, doble factor ni endurecimiento del login: eso es
la spec 005. No incluye reglas de nginx o Apache.

Dependencia: sustituye a la Basic Auth de dominio como frontera del staging. El
frontend y el futuro recolector pasan a depender de su application password, no
de su IP.

## 2. Archivos y responsabilidades

| Archivo | Responsabilidad |
|---|---|
| `includes/access.php` | Modo, guard REST, guard de web pública, XML-RPC y predicados comprobables |
| `headless-wp-kit.php` | Carga del módulo y versión 0.7.0 |
| `includes/settings.php` | Ajuste `access_mode`, saneado y fila en el panel |
| `profiles/core.php` | Feature `access_control` |
| `includes/capabilities.php` | Bloque `access` en la respuesta |
| `uninstall.php` | Limpieza del ajuste |
| `tests/access-smoke.php` | Humo de modos, autenticación y predicados |
| `readme.txt`, `README.md`, `VALIDATION.md` | Documentación y checklist |

## 3. Modo

```php
function hwk_access_mode(): string {
	if ( ! hwk_feature_enabled( 'access_control' ) ) {
		return 'open';
	}

	$mode = (string) hwk_get_setting( 'access_mode', 'open' );

	return in_array( $mode, array( 'open', 'rest', 'rest_and_web' ), true ) ? $mode : 'open';
}

function hwk_access_requires_auth(): bool {
	return 'open' !== hwk_access_mode();
}
```

`hwk_feature_enabled()` ya resuelve el perfil y su filtro, así que RF-13 queda
cubierto sin lógica extra. El saneado del ajuste aplica la misma lista blanca.

## 4. Guard REST

Se engancha en `rest_authentication_errors` **después** de
`rest_cookie_check_errors` (prioridad 100), porque ese filtro es el que anula
la sesión cuando falta el nonce (RF-5). Con prioridad 110:

```php
add_filter( 'rest_authentication_errors', 'hwk_access_rest_guard', 110 );

function hwk_access_rest_guard( $result ) {
	if ( is_wp_error( $result ) ) {
		return $result;
	}

	if ( ! hwk_access_requires_auth() || is_user_logged_in() ) {
		return $result;
	}

	return new WP_Error(
		'hwk_access_denied',
		__( 'Authentication required.', 'headless-wp-kit' ),
		array( 'status' => 401 )
	);
}
```

Notas:

- `is_user_logged_in()` cubre cookie con nonce y application password, porque
  ambas resuelven el usuario por `determine_current_user`.
- `rest_cookie_check_errors` devuelve `true` tanto con nonce válido como sin
  nonce, después de anular la sesión. Por eso `true` no se interpreta como
  «autenticado»: la señal fiable es el usuario actual. Lo detectó el humo.
- Un error previo (nonce inválido) se respeta tal cual.
- El filtro se aplica en `WP_REST_Server::serve_request()`, así que
  `rest_do_request()` no lo ejerce (RF-15). El test debe invocar
  `apply_filters( 'rest_authentication_errors', null )`.
- Cubre `/wp-json` y `?rest_route=` porque ambos caminos acaban en
  `serve_request()` (RF-3, D7).

## 5. Guard de web pública

Se separa el predicado del efecto para poder testearlo sin `exit`:

```php
function hwk_access_web_denied(): bool {
	if ( 'rest_and_web' !== hwk_access_mode() || is_user_logged_in() ) {
		return false;
	}

	return ! is_admin() && ! is_robots() && ! is_favicon();
}

add_action( 'template_redirect', 'hwk_access_web_guard', 1 );

function hwk_access_web_guard(): void {
	if ( ! hwk_access_web_denied() ) {
		return;
	}

	status_header( 404 );
	nocache_headers();
	exit;
}
```

- Prioridad 1 para ejecutarse antes de las plantillas y de las redirecciones del
  kit.
- `is_admin()` deja pasar el panel, que ya exige sesión por su cuenta.
- `is_robots()` mantiene `robots.txt` con su `Disallow: /`.
- `/wp-login.php`, `/wp-cron.php` y `admin-ajax.php` no pasan por
  `template_redirect`, así que quedan fuera sin excepción explícita (RF-7,
  D9).
- Los ficheros estáticos los sirve el servidor web; el guard no los ve.

## 6. XML-RPC

```php
add_action( 'init', 'hwk_access_block_xmlrpc', 1 );

function hwk_access_block_xmlrpc(): void {
	if ( hwk_access_xmlrpc_denied() ) {
		status_header( 404 );
		nocache_headers();
		exit;
	}
}

function hwk_access_xmlrpc_denied(): bool {
	return hwk_access_requires_auth()
		&& defined( 'XMLRPC_REQUEST' )
		&& XMLRPC_REQUEST;
}
```

`XMLRPC_REQUEST` se define en `xmlrpc.php` antes de cargar WordPress, así que
en `init` ya está disponible. Las application passwords de REST no usan
XML-RPC (D6).

## 7. Ajuste y panel

En `hwk_default_settings()`: `'access_mode' => 'open'`.

En `hwk_sanitize_settings()`, lista blanca de los tres valores con `open` como
fallback, y se conserva el resto de claves.

En el panel, una fila nueva después de *Preview TTL*:

- `<select>` con **Open**, **REST only** y **REST and public site**.
- Descripción: las personas entran con su usuario de WordPress; las máquinas,
  con una application password. No sustituye a la autenticación de WordPress ni
  crea credenciales nuevas.
- Aviso cuando el modo no es `open`: `wp-login.php` sigue abierto a internet.

## 8. Capabilities

Añadir al array de respuesta:

```php
'access' => array(
	'enabled' => hwk_access_requires_auth(),
	'mode'    => hwk_access_mode(),
),
```

Sin secretos, sin IPs y sin rutas. Con un modo protegido la propia respuesta
exige autenticación, así que solo la lee quien ya tiene credencial (D8).

## 9. Compatibilidad y casos límite

| Caso | Resultado |
|---|---|
| `access_mode` en `open` | Idéntico a 0.6.0 |
| Feature desactivada desde el perfil | Guard inactivo aunque el modo sea protegido |
| Valor de ajuste desconocido | Se normaliza a `open` |
| `?rest_route=/wp/v2/posts` | 401 sin credenciales |
| Cookie sin nonce | Tratada como anónima |
| Application password inválida | 401 |
| Usuario Suscriptor autenticado | Pasa el guard; 403 donde falte permiso |
| `rest_and_web` con `/` | 404 sin cuerpo |
| `rest_and_web` con `/robots.txt` | 200 con `Disallow: /` |
| `rest_and_web` con feed | 404 |
| Preview abierta por editor | Funciona |
| Preview abierta por anónimo | 404 |
| Cron por loopback | Funciona |
| WP-CLI | Funciona |

## 10. Tests

`tests/access-smoke.php`, cargado con `wp-load.php`:

1. `hwk_access_mode()` devuelve `open` por defecto y con un valor inválido.
2. Con el modo `rest` y sin usuario, `apply_filters( 'rest_authentication_errors', null )`
   devuelve un `WP_Error` con estado 401.
3. Con usuario autenticado, devuelve el valor original.
4. Un `WP_Error` previo se conserva sin sustituir.
5. `hwk_access_web_denied()` es falso en `open`, falso con sesión y verdadero
   sin sesión en `rest_and_web`.
6. `hwk_access_xmlrpc_denied()` es falso en `open`.
7. `/capabilities` incluye `access.mode` y `access.enabled`.
8. Restaurar ajuste y usuario al terminar.

El test fuerza la feature con el filtro `hwk_feature_enabled` y el modo con la
opción `hwk_settings`; no modifica perfiles.

## 11. Entrega y verificación

1. Implementar y ejecutar el humo en la VM: `ACCESS SMOKE OK`.
2. En staging, con `rest`: 401 en `/wp-json` y `?rest_route=` sin credenciales;
   200 con application password; editor de bloques operativo.
3. Con `rest_and_web`: `/` devuelve 404 en incógnito; `/wp-login.php` responde;
   `/wp-admin/` sigue funcionando.
4. Comprobar `robots.txt` y que `/capabilities` informa del modo.
5. Subir la versión a 0.7.0 y anotar la validación.

## 12. Orden de implementación

1. Módulo, modo y feature (T1).
2. Guard REST (T2).
3. Guard de web pública y XML-RPC (T3).
4. Ajuste, panel y capabilities (T4).
5. Tests de humo (T5).
6. Documentación y versión (T6).
7. Validación en staging (T7).
