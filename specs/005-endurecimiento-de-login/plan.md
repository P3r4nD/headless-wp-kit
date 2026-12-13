---
estado: aprobado
actualizado: 2026-12-13
---

# Plan 005 — Endurecimiento del login

## 1. Alcance

Implementa la spec 005: mensajes de login genéricos, límite de intentos por IP y
por usuario, cierre de las pantallas de inscripción y de `?author=N`, con avisos
en el panel.

No incluye doble factor, captcha, servicios externos ni límite del
restablecimiento de contraseña.

Dependencia: se apoya en la spec 004 para que `wp-login.php` sea la única puerta
anónima. Funciona igual con la 004 desactivada, pero el valor es menor.

## 2. Archivos y responsabilidades

| Archivo | Responsabilidad |
|---|---|
| `includes/login-guard.php` | Ajustes, IP de cliente, contadores, bloqueo, mensajes, inscripción y `?author` |
| `headless-wp-kit.php` | Carga del módulo y versión 0.7.1 |
| `includes/settings.php` | Cuatro claves nuevas, saneado y filas del panel |
| `profiles/core.php` | Feature `login_hardening` |
| `tests/login-smoke.php` | Humo de mensajes, umbral, bloqueo y limpieza |
| `readme.txt`, `README.md`, `VALIDATION.md` | Documentación y checklist |

## 3. Ajustes

En `hwk_default_settings()`:

```php
'login_hardening' => 'off',
'login_attempts'  => 5,
'login_window'    => 900,
'login_lockout'   => 900,
```

- `login_hardening`: `off` o `on`. Un valor distinto cae en `off`.
- `login_attempts`: entre 1 y 20.
- `login_window` y `login_lockout`: entre 60 y 86400 segundos.

La feature `login_hardening` va en el perfil `core`. Si está desactivada, todo
queda inactivo aunque el ajuste diga `on` (RF-15).

## 4. IP de cliente

```php
function hwk_login_client_ip(): string {
	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : '';

	return false !== filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '0.0.0.0';
}
```

No se lee `X-Forwarded-For`: lo controla el cliente. La IP real tiene que llegar
en `REMOTE_ADDR`, que es lo que hace `mod_remoteip` cuando el proxy está bien
configurado. Si el panel detecta `127.0.0.1` o `::1`, avisa de que todos los
usuarios compartirían contador.

## 5. Contadores

Transitorios, con clave derivada para no guardar datos en claro (D7, RF-9):

```php
$ip_key   = 'hwk_login_ip_' . md5( hwk_login_client_ip() );
$user_key = 'hwk_login_user_' . md5( strtolower( $username ) );
```

Cada transitorio guarda un entero con el número de fallos y se escribe con el
TTL de la ventana.

- Fallo: incrementa ambos contadores.
- Éxito: borra ambos contadores de esa IP y de ese usuario.
- Bloqueo: se calcula a partir del contador que haya superado el umbral, con un
  transitorio `hwk_login_lock_*` que guarda el instante de fin.

## 6. Enganche

```php
add_filter( 'authenticate', 'hwk_login_check_lockout', 5, 3 );
add_action( 'wp_login_failed', 'hwk_login_record_failure' );
add_action( 'wp_login', 'hwk_login_clear_counters', 10, 2 );
```

- **`authenticate` en prioridad 30**: los callbacks de credenciales corren en
  prioridad 20 y sobrescriben un `WP_Error` devuelto antes, así que un filtro
  en prioridad 5 no bloquearía una contraseña correcta. En prioridad 30 el
  bloqueo se aplica después de validar la contraseña y la rechaza igualmente
  (RF-4). El coste del hash se paga durante el bloqueo; es aceptable en v1.
- **`wp_login_failed`**: cuenta el fallo. También se dispara cuando el bloqueo
  corta el intento, así que un ataque sostenido mantiene el bloqueo activo.
  Es intencionado, estilo fail2ban.
- **`wp_login`**: limpia contadores.
- Las application passwords no pasan por `wp_authenticate()`, así que no cuentan
  ni se bloquean (RF-8, D3). Las sesiones por cookie tampoco.

## 7. Mensajes

```php
add_filter( 'login_errors', 'hwk_login_generic_errors' );
```

Se sustituyen por un único texto los códigos `invalid_username`, `invalid_email`,
`incorrect_password` y `authentication_failed`. Se conservan `empty_username` y
`empty_password` (RF-3).

El mensaje de bloqueo es otro texto genérico con el tiempo restante, sin indicar
qué contador lo disparó (RF-7). No se revela si el usuario existe.

## 8. Enumeración e inscripción

- `?author=N`: en `template_redirect` prioridad 1, si existe `$_GET['author']`
  y no es una petición de administración, se devuelve 404 (RF-10, D9).
- `wp-signup.php` y `wp-registration.php`: en `init`, si el script solicitado es
  uno de esos, 404 (RF-11).
- `users_can_register`: el kit **no** lo cambia. Si está activo, el panel muestra
  un aviso (RF-12, D6).

Los tres se implementan con predicados separados (`hwk_login_author_denied()`,
`hwk_login_signup_denied()`) para poder testearlos sin `exit`.

## 9. Panel y auditoría

Filas nuevas, después del modo de acceso de la 004:

- **Login hardening** (`off` / `on`).
- **Attempts**, **Window** y **Lockout**, en número de intentos y segundos.
- Texto de ayuda: las application passwords no se ven afectadas.
- IP de cliente detectada, en solo lectura.
- Avisos: registro abierto e IP de loopback.

Auditoría (RF-14):

```php
hwk_audit_log(
	'access.login_locked',
	'user',
	0,
	array( 'ip' => hwk_login_client_ip(), 'scope' => 'ip|user', 'minutes' => 15 )
);
```

Sin contraseña y sin nombre de usuario intentado (D5).

## 10. Compatibilidad y casos límite

| Caso | Resultado |
|---|---|
| Endurecimiento en `off` | Comportamiento anterior |
| Feature desactivada | Inactivo aunque el ajuste esté en `on` |
| Usuario inexistente | Mismo mensaje que contraseña incorrecta |
| Campo vacío | Mensaje propio de WordPress |
| Umbral superado por IP | Bloqueo aunque la contraseña sea correcta |
| Umbral superado por usuario | Bloqueo desde otra IP |
| Login correcto | Contadores a cero |
| Application password | Nunca cuenta ni se bloquea |
| Proxy sin `mod_remoteip` | Todos comparten `127.0.0.1`; el panel avisa |
| Transitorios perdidos | El contador se reinicia |
| `?author=1` | 404 |
| `wp-signup.php` | 404 |
| XML-RPC | Lo cierra la 004; aquí no se toca |

## 11. Tests

`tests/login-smoke.php`:

1. `hwk_login_hardening_enabled()` respeta feature y ajuste.
2. `hwk_login_generic_errors()` devuelve el mismo texto para
   `invalid_username` y `incorrect_password`, y deja pasar `empty_username`.
3. Cinco fallos con la misma IP y usuario dejan `hwk_login_is_locked()` en
   verdadero.
4. Un sexto intento con contraseña correcta sigue bloqueado.
5. `hwk_login_clear_counters()` borra ambos contadores y el bloqueo.
6. `hwk_login_author_denied()` y `hwk_login_signup_denied()` responden según la
   petición simulada.
7. Limpieza de transitorios al final.

Las application passwords se validan a mano: una petición REST con credencial
válida funciona con el login bloqueado (RF-8).

## 12. Entrega y verificación

1. Implementar y ejecutar el humo: `LOGIN SMOKE OK`.
2. En staging: activar, comprobar mensajes idénticos para usuario inexistente y
   contraseña incorrecta.
3. Provocar el bloqueo, verificar que la contraseña correcta también falla y que
   una application password sigue funcionando.
4. Comprobar `?author=1`, `wp-signup.php` y el aviso de registro.
5. Subir la versión a 0.7.1 y anotar la validación.

## 13. Orden de implementación

1. Módulo, ajustes y feature (T1).
2. IP, contadores y bloqueo (T2).
3. Mensajes genéricos (T3).
4. Enumeración e inscripción (T4).
5. Panel, auditoría y tests (T5).
6. Documentación, versión y validación (T6).
