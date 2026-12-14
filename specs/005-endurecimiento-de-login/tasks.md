---
estado: implementado
actualizado: 2026-12-13
---

# Tareas 005 — Endurecimiento del login

Orden de dependencia. Cada tarea deja la suite del kit en verde o añade sus
tests.

- [x] **T1. Módulo, ajustes y feature.** Crear `includes/login-guard.php`,
  cargarlo desde `headless-wp-kit.php`, añadir las cuatro claves de ajuste, su
  saneado y la feature `login_hardening` al perfil `core`.
  RF-1, RF-13, RF-15
  - Hecho cuando: con el ajuste en `off` no cambia nada; con un valor inválido se
    normaliza; con la feature apagada queda inactivo.

- [x] **T2. IP, contadores y bloqueo.** Implementar la IP de cliente, los
  transitorios por IP y por usuario, el enganche en `authenticate`,
  `wp_login_failed` y `wp_login`.
  RF-4, RF-5, RF-6, RF-8, RF-9
  - Hecho cuando: superado el umbral, la contraseña correcta se rechaza; un
    login correcto limpia los contadores; una application password no cuenta.

- [x] **T3. Mensajes genéricos.** Filtrar `login_errors` y devolver un mensaje de
  bloqueo genérico con tiempo restante.
  RF-2, RF-3, RF-7
  - Hecho cuando: usuario inexistente y contraseña incorrecta dan el mismo
    texto, y los campos vacíos conservan su mensaje.

- [x] **T4. Enumeración e inscripción.** Cerrar `?author=N`, `wp-signup.php` y
  `wp-registration.php` con 404, con predicados comprobables.
  RF-10, RF-11
  - Hecho cuando: `?author=1` devuelve 404 y las pantallas de inscripción
    también.

- [x] **T5. Panel, auditoría y tests.** Añadir filas de ajuste, IP detectada,
  avisos de registro e IP de loopback, la entrada de auditoría y
  `tests/login-smoke.php`.
  RF-12, RF-14, RNF-5
  - Hecho cuando: el panel avisa de registro abierto y de loopback, la auditoría
    no guarda credenciales y el humo pasa.

- [ ] **T6. Documentación, versión y validación.** Actualizar `readme.txt`,
  `README.md` y `VALIDATION.md`; subir a 0.7.1 y validar en staging.
  RF-16, RNF-2, RNF-4
  - Hecho cuando: la documentación explica el límite, la exclusión de
    application passwords y el requisito de IP real.
  - 2026-12-14: validado en staging con el kit 0.7.1 y después 0.8.0.
    `?author=1`, `wp-signup.php` y la API anónima cerrados; login con el mensaje
    genérico.
