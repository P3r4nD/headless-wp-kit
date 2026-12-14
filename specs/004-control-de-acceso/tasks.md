---
estado: implementado
actualizado: 2026-12-13
---

# Tareas 004 — Control de acceso al CMS

Orden de dependencia. Cada tarea deja la suite del kit en verde o añade sus
tests.

- [x] **T1. Módulo, modo y feature.** Crear `includes/access.php`, cargarlo desde
  `headless-wp-kit.php`, añadir la feature `access_control` al perfil `core` y
  exponer `hwk_access_mode()` y `hwk_access_requires_auth()`.
  RF-1, RF-2, RF-13
  - Hecho cuando: con la feature apagada el modo es `open`; con ella encendida
    y un valor inválido, también.

- [x] **T2. Guard REST.** Filtrar `rest_authentication_errors` en prioridad 110
  y devolver 401 a las peticiones no autenticadas.
  RF-3, RF-4, RF-5, RF-15
  - Hecho cuando: sin credenciales, `/wp-json/...` y `?rest_route=...` dan 401;
    con application password o cookie con nonce, 200; un error previo se
    conserva.

- [x] **T3. Web pública y XML-RPC.** Añadir `hwk_access_web_denied()` y el 404 en
  `template_redirect`, más el cierre de `/xmlrpc.php`.
  RF-6, RF-7, RF-8, RF-12
  - Hecho cuando: en `rest_and_web` la raíz da 404 sin sesión, el panel y el
    login siguen accesibles y `/robots.txt` responde.

- [x] **T4. Ajuste, panel y capabilities.** Añadir `access_mode` a los ajustes,
  su saneado, la fila del panel y el bloque `access` de `/capabilities`.
  RF-1, RF-2, RF-9
  - Hecho cuando: el panel guarda los tres valores, un valor raro se normaliza
    y `/capabilities` informa del modo.

- [x] **T5. Tests de humo.** Crear `tests/access-smoke.php` con los ocho casos
  del plan.
  RNF-5
  - Hecho cuando: el humo pasa y restaura ajuste y usuario.

- [x] **T6. Documentación y versión.** Actualizar `readme.txt`, `README.md`,
  `VALIDATION.md` y `uninstall.php`; subir a 0.7.0.
  RF-10, RF-14, RNF-4
  - Hecho cuando: la documentación explica los tres modos y la salvedad del
    contrato público.

- [x] **T7. Validación en staging.** Activar `rest` y después `rest_and_web`, y
  comprobar los criterios de finalización.
  RF-3, RF-6, RF-9
  - Hecho cuando: el front lee con su application password, el editor de bloques
    funciona y el acceso anónimo queda cerrado.
  - 2026-12-14: `npm run test:staging` en verde con `apa-reader`. Modo
    `rest_and_web`, anónimo cerrado (401 en `/wp-json/` y `?rest_route=`, 404 en
    la web, XML-RPC 404), front leyendo con su application password, Suscriptor
    con 403 en `/wp/v2/settings`. Editor de bloques confirmado por el
    propietario: los cambios se guardan y tienen efecto.
