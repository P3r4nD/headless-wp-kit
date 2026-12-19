---
estado: aprobado
actualizado: 2026-12-19
---

# Plan 009 — Lectura pública de visitas históricas de artículos

## 1. Alcance

Implementa la spec 009: ruta pública `GET /wp-json/headless/v1/post-views`
que devuelve las visitas históricas de `post_views` de los posts publicados,
filtradas por idioma cuando Polylang está activo, y su anuncio en
`capabilities`. No implementa escritura, contadores, tablas ni panel.

## 2. Archivos y responsabilidades

| Archivo | Responsabilidad |
|---|---|
| `includes/post-views.php` | Registro de la ruta, validación de idioma, consulta de posts publicados, lectura de `post_views`, normalización y contrato |
| `headless-wp-kit.php` | Carga del módulo y constante `HWK_POST_VIEWS_CONTRACT`, versión 0.10.0 |
| `includes/capabilities.php` | Bloque `post_views` |
| `tests/post-views-smoke.php` | Humo del contrato, filtrado, orden, tipos, 400 y capabilities |
| `readme.txt`, `README.md`, `VALIDATION.md` | Documentación y validación |
| `package.json`, `package-lock.json` | Versión 0.10.0 |

## 3. Contrato

### Petición

```text
GET /wp-json/headless/v1/post-views?lang=es
```

| Parámetro | Tipo | Obligatorio | Descripción |
|---|---|---|---|
| `lang` | string (enum) | Sí con Polylang; no se declara sin Polylang | Idioma configurado en Polylang. |

### Respuesta 200

```json
{
  "contract": 1,
  "lang": "es",
  "items": [
    { "id": 13080, "views": 0 },
    { "id": 13897, "views": 24283 }
  ]
}
```

- `items` se ordena por `id` ascendente.
- `views` es entero `>= 0`; meta ausente, no numérica o negativa se convierte
  en `0`.
- Solo incluye posts `post`/`publish` del idioma pedido (o todos sin Polylang).
- Cabecera `Cache-Control: public, max-age=60`.

### Errores

| Caso | HTTP | Código |
|---|---|---|
| `lang` ausente o vacío con Polylang | 400 | `rest_missing_callback_param` / `rest_invalid_param` |
| `lang` desconocido con Polylang | 400 | `rest_invalid_param` |

## 4. Algoritmo

1. Registrar la ruta en `rest_api_init` con `permission_callback => __return_true`.
2. Declarar `lang` obligatorio con el enum de `hwk_languages()` cuando
   `hwk_language_available()` sea cierto.
3. Consultar `get_posts()` con `post_type=post`, `post_status=publish`,
   `posts_per_page=-1`, `fields=ids`, `orderby=ID`, `order=ASC`,
   `no_found_rows=true` y `lang` cuando Polylang está activo.
4. Llamar a `update_postmeta_cache()` con los ids devueltos y leer
   `get_post_meta($id, 'post_views', true)` de cada uno.
5. Normalizar el valor: si es numérico, `max(0, (int) $raw)`; en cualquier otro
   caso `0`.
6. Devolver `contract`, `lang` (cadena vacía sin Polylang), `items` y cabecera
   de caché.

## 5. Interfaz pública

`capabilities` añade:

```json
"post_views": {
  "enabled": true,
  "contract": 1,
  "endpoint": "/headless/v1/post-views"
}
```

## 6. Tests

`tests/post-views-smoke.php`:

1. Ruta registrada y argumento `lang` con enum cuando Polylang está activo.
2. Respuesta ES 200, contrato 1, idioma `es`, entradas con `id`/`views` de tipo
   entero, orden ascendente y sin duplicados.
3. Todos los ids son posts publicados en ES; hay entradas con `views > 0` y con
   `views === 0`.
4. Respuesta FR 200, idioma `fr`, ids de posts publicados en FR.
5. `lang` ausente, vacío o desconocido responde 400.
6. `capabilities` anuncia `post_views` con `enabled`, `contract: 1` y endpoint.

## 7. Entrega y verificación

1. `php -l` de los archivos tocados.
2. `tests/post-views-smoke.php` en el WordPress del laboratorio:
   `POST VIEWS SMOKE OK`.
3. Peticiones HTTP reales al laboratorio para ES, FR y error 400.
4. Versión 0.10.0, README, readme.txt y VALIDATION actualizados.
5. Staging y producción sin tocar.
