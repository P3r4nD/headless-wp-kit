---
estado: aprobado
actualizado: 2026-12-17
---

# Plan 007 — Menú público por ubicación e idioma

## 1. Alcance

Implementa la spec 007: ruta pública `GET /wp-json/headless/v1/menu` que
resuelve el menú clásico por ubicación e idioma (Polylang cuando está activo),
devuelve las entradas normalizadas en orden y anuncia el contrato en
`capabilities`.

No incluye render del menú, árbol anidado, escritura de menús ni navegaciones en
bloque.

## 2. Archivos y responsabilidades

| Archivo | Responsabilidad |
|---|---|
| `includes/menu.php` | Ruta REST, validación de parámetros, resolución del menú por ubicación e idioma, normalización y filtrado de entradas |
| `headless-wp-kit.php` | Carga del módulo, constante `HWK_MENU_CONTRACT`, versión 0.9.0 |
| `includes/capabilities.php` | Bloque `menu` |
| `tests/menu-smoke.php` | Humo del contrato y de la resolución ES/FR |
| `readme.txt`, `README.md`, `VALIDATION.md` | Documentación y validación |

## 3. Contrato

### Petición

```text
GET /wp-json/headless/v1/menu?location=primary&lang=es
```

| Parámetro | Tipo | Obligatorio | Descripción |
|---|---|---|---|
| `location` | string | Sí | Clave de ubicación registrada por el tema. |
| `lang` | string (enum) | Sí con Polylang; no se declara sin Polylang | Idioma configurado en Polylang. |

### Respuesta 200

```json
{
  "contract": 1,
  "location": "primary",
  "lang": "es",
  "menu": {
    "id": 3173,
    "name": "Categories - Español",
    "slug": "categories-espanol"
  },
  "items": [
    {
      "id": 13945,
      "order": 1,
      "parent": 0,
      "type": "taxonomy",
      "object": "category",
      "object_id": 2330,
      "title": "Períodos",
      "url": "https://wp.lab.localhost:8443/es/periodos/"
    }
  ]
}
```

- `items` se ordena por `order` ascendente y, en empate, por `id` ascendente.
- `parent` es el ID de la entrada de menú padre (`0` en la raíz).
- `object_id` es el ID del objeto enlazado (categoría, página, post, etc.).

### Errores

| Caso | HTTP | Código |
|---|---|---|
| `location` ausente o vacío | 400 | `rest_missing_callback_param` / `rest_invalid_param` |
| `lang` ausente, vacío o desconocido con Polylang | 400 | `rest_missing_callback_param` / `rest_invalid_param` |
| Ubicación, idioma o menú sin asignar | 404 | `hwk_menu_not_found` |

## 4. Resolución del menú

```text
hwk_menu_resolve_id(location, lang):
  si Polylang está activo:
    opciones = get_option('polylang')
    tema = get_stylesheet()
    si opciones['nav_menus'][tema][location][lang] existe:
      devolver absint(valor)
    devolver 0

  ubicaciones = get_nav_menu_locations()
  si ubicaciones[location] existe:
    devolver absint(ubicaciones[location])
  devolver 0
```

Comprobado en el laboratorio: `get_nav_menu_locations()` devuelve
`primary → 1422` (francés, idioma por defecto), mientras que la opción de
Polylang guarda `harrison-child/primary/es = 3173` y
`harrison-child/primary/fr = 1422`.

## 5. Normalización

Para cada `WP_Post` de tipo `nav_menu_item` devuelto por
`wp_get_nav_menu_items($menu_id)`:

1. Si `type = post_type`, exigir que el post enlazado exista y esté en
   `publish`; si no, se omite.
2. Si `type = taxonomy`, exigir que el término exista; si no, se omite.
3. Tomar `id = ID`, `order = menu_order`, `parent = menu_item_parent`,
   `type`, `object`, `object_id`, `title = wp_strip_all_tags(title)`,
   `url`.
4. Ordenar por `order` y `id` ascendentes.

La respuesta se envía con `Cache-Control: public, max-age=60`.

## 6. Enganche

`add_action( 'rest_api_init', 'hwk_register_menu_route' );` en
`includes/menu.php`, cargado desde `headless-wp-kit.php` después de
`includes/language.php` (usa `hwk_language_available()` y `hwk_languages()`).

`hwk_menu_route_args()` declara `location` obligatorio y, solo si Polylang está
activo, `lang` obligatorio con `enum => hwk_languages()`; WordPress valida antes
del callback.

## 7. Interfaz pública

`GET /wp-json/headless/v1/capabilities` añade:

```json
"menu": {
  "enabled": true,
  "contract": 1,
  "endpoint": "/headless/v1/menu"
}
```

## 8. Tests

`tests/menu-smoke.php` (con WordPress cargado o `wp eval-file`):

1. La ruta `/headless/v1/menu` está registrada y declara `location` y `lang`
   con el enum de idiomas.
2. `hwk_menu_resolve_id('primary', 'es')` devuelve el menú 3173 y con `fr`, el
   1422.
3. `GET /headless/v1/menu?location=primary&lang=es` responde 200 con
   `contract: 1`, `lang: es`, `menu.id` y lista de entradas no vacía; incluye
   `Períodos` con `parent: 0`, `type: taxonomy`, `object: category`.
4. Las entradas están ordenadas por `order` y `id` ascendentes y llevan todos
   los campos del contrato.
5. `lang=fr` devuelve un menú distinto (1422) y entradas en francés.
6. `lang=` y `lang=xx` responden 400; `location=` y `location` ausente, 400.
7. Una ubicación inexistente responde 404.
8. `capabilities` anuncia `menu.enabled`, `contract` y `endpoint`.

## 9. Entrega y verificación

1. `php -l` de los archivos tocados.
2. `tests/menu-smoke.php` en verde: `MENU SMOKE OK`.
3. Petición HTTP real al WordPress del laboratorio para `es`, `fr`, 400 y 404.
4. Versión 0.9.0, README, readme.txt y VALIDATION actualizados.
5. En staging: subir el ZIP y comprobar el endpoint; producción queda fuera sin
   aprobación aparte.
