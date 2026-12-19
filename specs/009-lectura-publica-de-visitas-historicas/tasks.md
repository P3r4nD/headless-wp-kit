---
estado: implementada
actualizado: 2026-12-19
---

# Tareas 009 — Lectura pública de visitas históricas de artículos

- [x] **T1. Módulo y ruta pública.** Crear `includes/post-views.php` con la ruta
  `GET /headless/v1/post-views`, validación de `lang`, consulta de posts
  publicados, normalización de `post_views` y cabecera de caché; cargarlo en
  `headless-wp-kit.php` con `HWK_POST_VIEWS_CONTRACT`.
  RF-1–RF-8
  - Hecho cuando: el endpoint responde 200 para ES y FR, 400 para idioma
    inválido y no escribe datos.
  - Validado en laboratorio (2026-12-19): ES 200 con 582 entradas (482 con
    visitas, 100 a 0), FR 200 con 586 (489/97), `xx` y ausente 400,
    `Cache-Control: public, max-age=60`.

- [x] **T2. Capabilities y versión.** Añadir el bloque `post_views` y subir la
  versión del kit a 0.10.0.
  RF-9, RNF-1
  - Hecho cuando: `capabilities` incluye endpoint y contrato, y `HWK_VERSION`
    es 0.10.0.
  - Validado: `capabilities` devuelve versión 0.10.0 y `post_views` con
    `enabled: true`, `contract: 1` y `/headless/v1/post-views`.

- [x] **T3. Humo y documentación.** Crear `tests/post-views-smoke.php` y
  actualizar `README.md`, `readme.txt` y `VALIDATION.md` con la validación del
  laboratorio.
  RNF-4
  - Hecho cuando: el humo imprime `POST VIEWS SMOKE OK`, `php -l` pasa y la
    validación anota las peticiones HTTP.
  - Validado: `php -l` sin errores en los cuatro archivos y
    `POST VIEWS SMOKE OK` en `hl-wp-demo-wordpress`. Sin Polylang, staging y
    producción quedan no probados y sin tocar.
