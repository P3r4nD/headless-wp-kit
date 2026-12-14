---
estado: implementado
actualizado: 2026-12-14
---

# Tareas 006 — Idioma en la API REST

Orden de dependencia. Cada tarea deja la suite del kit en verde o añade sus
tests.

- [x] **T1. Módulo y detección de idiomas.** Crear `includes/language.php` con
  `hwk_language_available()`, `hwk_language_supported()` y
  `hwk_language_rest_post_types()`; cargarlo desde `headless-wp-kit.php`.
  RF-6, RF-7
  - Hecho cuando: sin Polylang el módulo no declara nada; con Polylang devuelve
    `fr` y `es`.

- [x] **T2. Declaración del parámetro.** Enganchar en `rest_api_init` prioridad
  10 y añadir `lang` a los parámetros de cada colección con el enum de idiomas.
  RF-2, RF-3, RF-4, RF-7
  - Hecho cuando: el esquema de `/wp/v2/posts` incluye `lang` y el enum contiene
    los idiomas configurados.

- [x] **T3. Filtro de consulta.** Trasladar `lang` a los argumentos de la
  consulta en `rest_{$type}_query`, sin tocar nada cuando falta.
  RF-1, RF-5, RF-9, RF-10
  - Hecho cuando: `?lang=fr` y `?lang=es` devuelven listas distintas y sin
    parámetro se mantiene el resultado anterior.

- [x] **T4. Capabilities.** Añadir el bloque `language_filter` sin cambiar los
  existentes.
  RF-8
  - Hecho cuando: `capabilities` informa de `enabled`, `param` y `languages`.

- [x] **T5. Humo.** Escribir `tests/language-smoke.php` con los diez casos del
  plan y ejecutarlo.
  RNF-4
  - Hecho cuando: imprime `LANGUAGE SMOKE OK`.

- [x] **T6. Documentación, versión y validación.** `readme.txt`, `README.md`,
  `VALIDATION.md` y versión 0.8.0; comprobar por HTTP en el WordPress
  desechable.
  RNF-1, RNF-2, RNF-3
  - Hecho cuando: la documentación describe el parámetro y la validación anota
    las peticiones y sus resultados.
