---
estado: aprobado
actualizado: 2026-12-14
---

# Plan 006 — Idioma en la API REST

## 1. Alcance

Implementa la spec 006: el parámetro `lang` en las colecciones REST filtra por
idioma, se declara en el esquema, valida con 400 y se anuncia en `capabilities`.

No incluye exponer el idioma de cada elemento, ni filtrar términos, usuarios o
medios.

Dependencia: Polylang. Sin él, el módulo no actúa (RF-6).

## 2. Archivos y responsabilidades

| Archivo | Responsabilidad |
|---|---|
| `includes/language.php` | Detección de idiomas, declaración del parámetro, filtro de consulta |
| `headless-wp-kit.php` | Carga del módulo y versión 0.8.0 |
| `includes/capabilities.php` | Bloque `language_filter` |
| `tests/language-smoke.php` | Humo del contrato |
| `readme.txt`, `README.md`, `VALIDATION.md` | Documentación y validación |

## 3. Por qué no basta con Polylang

Polylang respeta `lang` en `WP_Query`:

```text
WP_Query lang=fr -> 19
WP_Query lang=es -> 20
WP_Query sin lang -> 20,19,1
```

Pero no lo aplica en las colecciones REST: la petición `?lang=es` devuelve los
mismos elementos que sin parámetro. El kit no reimplementa el filtro: traslada el
parámetro de la petición a la consulta y deja que Polylang haga el trabajo (D3).

## 4. Enganche

`create_initial_rest_routes` corre en `rest_api_init` con prioridad **99**. Los
filtros deben estar registrados antes, así que el módulo engancha en prioridad
10, igual que el resto del kit:

```php
add_action( 'rest_api_init', 'hwk_language_register_rest_filters', 10 );
```

Los filtros por tipo de contenido se añaden en ese momento, cuando ya existen los
tipos registrados:

```php
foreach ( hwk_language_rest_post_types() as $type ) {
	add_filter( "rest_{$type}_collection_params", 'hwk_language_collection_params' );
	add_filter( "rest_{$type}_query", 'hwk_language_query', 10, 2 );
}
```

`rest_{$type}_collection_params` se aplica al construir la ruta, así que el
parámetro entra en el esquema y WordPress lo valida antes del callback (RF-2,
RF-3). `rest_{$type}_query` recibe los argumentos ya preparados de `WP_Query`.

## 5. Algoritmo

```text
hwk_language_available():
  ¿existe pll_languages_list?

hwk_language_rest_post_types():
  tipos con show_in_rest = true

hwk_language_register_rest_filters():
  si no hay Polylang -> no hacer nada            # RF-6
  para cada tipo -> declarar parámetro y filtro  # RF-7

hwk_language_collection_params(params):
  params['lang'] = { type: string, enum: hwk_languages() }   # RF-4

hwk_language_query(args, request):
  lang = request.get_param('lang')
  si lang es nulo -> args sin tocar                           # RF-5
  si no está soportado -> no se llega aquí: 400 antes         # RF-2
  args['lang'] = lang                                         # RF-1
```

La validación del `enum` la hace WordPress con `rest_validate_request_arg` antes
de ejecutar el callback. Un valor fuera del enum, incluido el vacío, produce
`400 rest_invalid_param` (RF-2, RF-3).

## 6. Decisiones

- **Delegar en Polylang** (`args['lang']`) en vez de añadir un `tax_query` sobre
  la taxonomía `language`. Alternativa descartada: es más explícita pero depende
  de una interioridad del plugin, mientras que `lang` es API documentada.
- **Registrar el parámetro solo con Polylang activo.** Alternativa descartada:
  declararlo siempre con el locale como único valor; en un sitio monolingüe
  convertiría una petición con `lang` en un 400 inesperado.
- **400 en vez de lista completa.** Alternativa descartada: ignorar el idioma
  desconocido y devolver todo, que es el comportamiento que ha causado el fallo.
- **Sin `lang`, sin filtro.** Alternativa descartada: usar el idioma por defecto
  del sitio, que sorprendería a cualquier consumidor y rompería la compatibilidad.

## 7. Casos límite

| Caso | Resultado |
|---|---|
| `?lang=fr` | Solo contenido francés |
| `?lang=es` | Solo contenido español |
| `?lang=xx` | 400 `rest_invalid_param` |
| `?lang=` | 400 `rest_invalid_param` |
| Sin `lang` | Sin filtro, como antes |
| Contenido sin idioma | Fuera de las listas filtradas |
| Polylang desactivado | Sin declaración y sin filtro |
| Idioma sin contenido | 200 con lista vacía |

## 8. Interfaz pública

`GET /wp-json/headless/v1/capabilities` añade un bloque, sin cambiar los
existentes:

```json
"language_filter": {
  "enabled": true,
  "param": "lang",
  "languages": ["fr", "es"]
}
```

## 9. Tests

`wp eval-file tests/language-smoke.php`:

1. `hwk_language_available()` refleja si Polylang está cargado.
2. `hwk_languages()` devuelve `fr` y `es` con Polylang.
3. `hwk_language_is_supported()` acepta los configurados y rechaza otros.
4. Los argumentos de la colección incluyen `lang` con enum.
5. `hwk_language_query()` traslada `lang` y deja intactos los argumentos sin
   parámetro.
6. Petición REST real sin `lang`: devuelve todos los publicados.
7. Petición REST real con `lang=fr` y `lang=es`: devuelve solo el suyo.
8. Petición REST real con `lang=xx` y `lang=`: 400.
9. `capabilities` informa del filtro y de los idiomas.
10. Limpieza del contenido de prueba al final.

La comprobación por HTTP (`wp_remote_get` contra el WordPress desechable) se hace
a mano, porque el humo interno no reproduce la petición completa.

## 10. Entrega y verificación

1. Humo en verde: `LANGUAGE SMOKE OK`.
2. Petición HTTP en el WordPress desechable: `?lang=fr` y `?lang=es` devuelven
   listas distintas.
3. Versión 0.8.0 y validación anotada.
4. En staging: subir el ZIP, comprobar `?lang=xx` → 400 y que `/` y `/es/` no
   mezclan.
