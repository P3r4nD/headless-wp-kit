---
estado: implementado
actualizado: 2026-12-17
---

# Tareas 007 — Menú público por ubicación e idioma

- [x] **T1. Módulo y resolución del menú.** Crear `includes/menu.php` con
  `hwk_menu_resolve_id()`, `hwk_menu_route_args()`, `hwk_rest_menu()` y el
  registro de la ruta pública; cargarlo desde `headless-wp-kit.php`.
  RF-1–RF-5, RF-10
  - Hecho cuando: con Polylang, `primary`/`es` resuelve 3173 y `primary`/`fr`
    resuelve 1422; una ubicación sin menú devuelve 404.

- [x] **T2. Contrato y filtrado de entradas.** Devolver `contract`, `location`,
  `lang`, `menu` e `items` normalizados y ordenados; omitir posts no publicados
  y términos inexistentes; cabecera de caché.
  RF-6–RF-9
  - Hecho cuando: el JSON cumple el contrato del plan y las entradas del menú ES
    salen en orden con todos sus campos.

- [x] **T3. Validación de parámetros.** Declarar `location` y `lang` (enum) en
  los argumentos de la ruta para que WordPress responda 400 antes del callback.
  RF-2, RF-3
  - Hecho cuando: `lang=xx`, `lang=` y `location=` responden 400.

- [x] **T4. Capabilities.** Añadir el bloque `menu` sin cambiar los existentes.
  RF-11
  - Hecho cuando: `capabilities` incluye `enabled`, `contract` y `endpoint`.

- [x] **T5. Humo y documentación.** Crear `tests/menu-smoke.php`, subir la
  versión a 0.9.0 y actualizar `readme.txt`, `README.md` y `VALIDATION.md`.
  RNF-1–RNF-5
  - Hecho cuando: el humo imprime `MENU SMOKE OK` y la validación anota las
    peticiones HTTP del laboratorio.

## Nota de validación (2026-12-17)

- `php -l` de `includes/menu.php`, `includes/capabilities.php`,
  `tests/menu-smoke.php` y `headless-wp-kit.php`: OK.
- `tests/menu-smoke.php` en el WordPress del laboratorio: `MENU SMOKE OK`.
- Peticiones HTTP al WordPress del laboratorio (`wp.lab.localhost`):
  - `/wp-json/headless/v1/menu?location=primary&lang=es` → 200, contrato 1,
    menú 3173, 83 entradas.
  - `/wp-json/headless/v1/menu?location=primary&lang=fr` → 200, menú 1422.
  - `lang=xx`, `lang=` y `location=` → 400; ubicación inexistente → 404.
- Plugin actualizado en el WordPress del laboratorio (`hl-wp-demo-wordpress`),
  versión 0.9.0. Staging y producción quedan fuera de esta actualización.
