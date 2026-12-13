---
estado: aprobada
actualizado: 2026-12-13
---

# Spec 004 — Control de acceso al CMS

Estado: aprobada e implementada (2026-12-13). Validación en staging pendiente (T7).

## 1. Contexto y objetivo

El kit endurece el CMS para buscadores (`cms_noindex`), pero no impide que
cualquiera con la URL lea la API REST ni el sitio. En un staging headless eso
obliga a poner una capa de autenticación HTTP delante del dominio, y esa capa
choca con el mecanismo de credenciales de WordPress:

- La Basic Auth del servidor web y las application passwords comparten la
  cabecera `Authorization`; no se pueden enviar las dos a la vez.
- Eximir por IP depende de que la IP del operador sea fija y de que el proxy
  reescriba la IP real; si cambia, el acceso se rompe sin avisar.
- Un filtro por prefijo de URL (`/wp-json`) se salta con
  `/?rest_route=/wp/v2/posts`, que WordPress resuelve igual.

El objetivo es que el kit decida quién puede leer el CMS **con la autenticación
de WordPress**: sin capa HTTP, sin listas de IP y sin depender de la red del
operador.

## 2. Usuarios

- **Administrador del sitio:** activa el modo y comprueba que el panel sigue
  funcionando.
- **Editor:** usa wp-admin y el editor de bloques como hasta ahora.
- **App / frontend:** lee la API REST con una application password.
- **Operador:** importa contenido con su credencial.
- **Auditor:** comprueba qué modo está activo y qué queda expuesto.

## 3. Historias de usuario

- **HU-1.** Como administrador, quiero cerrar el CMS a lectores anónimos con un
  ajuste, sin tocar el servidor web.
- **HU-2.** Como editor, quiero que wp-admin y el editor de bloques sigan
  funcionando sin cambios.
- **HU-3.** Como frontend, quiero leer la API REST con mi application password.
- **HU-4.** Como administrador, quiero que el login, el panel y `robots.txt`
  sigan siendo alcanzables.
- **HU-5.** Como auditor, quiero que `/capabilities` diga qué modo está activo.

## 4. Definiciones

- **Guard:** comprobación de autenticación previa a servir una petición.
- **Autenticación:** ¿hay una credencial válida? La resuelve WordPress
  (cookie de sesión o application password).
- **Autorización:** ¿puede este usuario hacer esto? La resuelven los
  `permission_callback` de cada ruta.
- **Modo:** `open`, `rest` o `rest_and_web`.
- **Web pública:** las plantillas del tema, los feeds y el resto del sitio que
  no es `wp-admin`, `wp-login.php` ni la API REST.
- **Ruta exenta:** ruta que sigue siendo alcanzable sin autenticación.

Las dos capas son independientes: **el guard autentica; la autorización no
cambia**. Un usuario autenticado con rol Suscriptor pasa el guard y sigue
recibiendo 403 donde su rol no alcanza.

## 5. Requisitos funcionales

- **RF-1.** El kit expone la feature `access_control`, activa en el perfil
  `core` y, por herencia, en los demás perfiles, con un ajuste `access_mode`
  por defecto `open`.
- **RF-2.** `access_mode` admite exactamente `open`, `rest` y `rest_and_web`;
  cualquier otro valor se normaliza a `open`.
- **RF-3.** EN modo `rest` o `rest_and_web`, TODA petición REST no autenticada
  devuelve 401 con un cuerpo de error REST. Cubre `/wp-json/...` y
  `?rest_route=...`.
- **RF-4.** Una petición REST autenticada por application password o por cookie
  con nonce válido sigue su curso y sus permisos no cambian.
- **RF-5.** Una petición con cookie pero sin nonce se trata como anónima, igual
  que hace WordPress.
- **RF-6.** EN modo `rest_and_web`, una petición a la web pública no
  autenticada devuelve 404, sin cuerpo y sin caché.
- **RF-7.** Siguen siendo alcanzables sin autenticación: `/wp-login.php`,
  `/wp-admin/` y `/wp-admin`, `/wp-cron.php`, `/robots.txt`, `/.well-known/` y
  los ficheros estáticos que sirve el servidor web sin ejecutar PHP.
- **RF-8.** EN modo `rest` o `rest_and_web`, `/xmlrpc.php` devuelve 404.
- **RF-9.** `GET /headless/v1/capabilities` informa del modo activo en
  `access.mode`, sin secretos, IPs ni rutas internas.
- **RF-10.** Con `access_mode` en `open` el comportamiento es idéntico al de la
  versión 0.6.0.
- **RF-11.** El guard no guarda, compara ni registra direcciones IP, y no
  depende de la red del cliente.
- **RF-12.** El guard no rompe el cron por loopback, WP-CLI, `admin-ajax.php`,
  la subida de medios, las previews ni las redirecciones del kit.
- **RF-13.** Si la feature se desactiva desde el perfil, el guard queda
  inactivo aunque el ajuste tenga un modo protegido.
- **RF-14.** `uninstall.php` elimina el ajuste nuevo con el resto de opciones.
- **RF-15.** Las peticiones REST internas de PHP (`rest_do_request()`) no pasan
  por el guard: protege HTTP, no el código del propio sitio.

## 6. Requisitos no funcionales

- **RNF-1.** Seguridad: 401 y 404 sin revelar rutas, versiones ni perfiles; sin
  secretos ni IPs en logs.
- **RNF-2.** Compatibilidad hacia atrás: `open` por defecto y misma salida que
  0.6.0.
- **RNF-3.** Rendimiento: una comprobación por petición, sin consultas
  adicionales a base de datos.
- **RNF-4.** i18n: cadenas en inglés con `__()` y traducción al español, como
  el resto del panel.
- **RNF-5.** Tests: humo de los tres modos y de los caminos de autenticación,
  sin `exit` en las funciones comprobables.

## 7. Casos límite

- `?rest_route=/wp/v2/posts` en lugar de `/wp-json/wp/v2/posts`.
- Cookie de sesión sin `X-WP-Nonce`.
- Application password inválida o usuario inexistente: 401, nunca 500.
- Peticiones `OPTIONS` de preflight sin credenciales.
- `wp-cron.php` invocado por loopback sin sesión.
- Preview del kit abierta por un editor autenticado y por un visitante anónimo.
- `robots.txt` y `favicon.ico` en modo `rest_and_web`.
- Feeds RSS en modo `rest_and_web`: son web pública y devuelven 404.
- `admin-ajax.php` sin sesión: no se bloquea en v1.
- Ficheros de `/wp-content/uploads/` servidos directamente por el servidor web.
- Instalación multisite.

## 8. Fuera de alcance

- Reglas de servidor web (nginx o Apache), listas de IP y VPN.
- Doble factor, captcha y servicios externos de autenticación.
- Límite de intentos y endurecimiento del login: spec 005.
- CORS y credenciales para navegadores de terceros.
- Control de acceso por ruta o por rol distinto del que ya aplica WordPress.
- Protección de los ficheros estáticos de `uploads`, que sirve el servidor web.
- Multisite.

## 9. Criterios de finalización

- Con `open`, la suite y el comportamiento son los de 0.6.0.
- Con `rest`, `curl` sin credenciales devuelve 401 tanto en `/wp-json/...` como
  en `?rest_route=...`; con application password devuelve 200; con sesión de
  navegador devuelve 200.
- Con `rest_and_web`, `/` devuelve 404 sin sesión, `/wp-login.php` responde y
  `/wp-admin/` sigue su curso.
- `/xmlrpc.php` devuelve 404 en los dos modos protegidos.
- `/capabilities` informa del modo activo.
- La suite del kit pasa.

## 10. Dudas abiertas

Ninguna. Resueltas en las decisiones D1–D10.

## 11. Decisiones

- **D1.** El guard vive en PHP, no en el servidor web.
- **D2.** El guard solo autentica; la autorización sigue en los
  `permission_callback`.
- **D3.** `open` por defecto para no romper instalaciones existentes.
- **D4.** 401 en REST y 404 en web pública: el 404 no confirma que haya un CMS.
- **D5.** Sin listas de IP ni dependencia de la red del cliente.
- **D6.** `/xmlrpc.php` se cierra en los modos protegidos; las application
  passwords de REST no lo necesitan.
- **D7.** Se engancha en el pipeline REST, no en la URL, para cubrir
  `?rest_route=`.
- **D8.** `/capabilities` y `/content-types` pasan a exigir autenticación en los
  modos protegidos; el contrato público del kit se documenta con esa salvedad.
- **D9.** `admin-ajax.php` queda abierto en v1: lo usa el editor y no expone
  contenido publicado por sí solo.
- **D10.** Las peticiones REST internas de PHP no pasan por el guard.
