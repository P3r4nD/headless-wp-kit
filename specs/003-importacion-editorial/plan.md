---
estado: aprobado
actualizado: 2026-12-12
---

# Plan 003 — Importación editorial de contenido

## 1. Alcance

Implementa la spec 003: ampliar `POST /headless/v1/import` para aceptar
`content`, `excerpt` y `categories`, manteniendo validación, dry-run,
prevalidación todo-o-nada, idempotencia e informe por ítem de la spec 002.

No incluye descarga de imágenes, creación de términos, etiquetas, autores,
fechas programadas ni traducciones automáticas.

Dependencia: la app 003 necesita este contrato para publicar una exposición
completa. La compatibilidad con la spec 002 es obligatoria.

## 2. Archivos y responsabilidades

| Archivo | Responsabilidad |
|---|---|
| `includes/import.php` | Claves permitidas, saneado, validación de categorías, aplicación y auditoría |
| `tests/import-smoke.php` | Humo de contenido, extracto, categorías, dry-run, actualización y tipos |
| `VALIDATION.md` | Checklist del contrato editorial |
| `headless-wp-kit.php` | Versión 0.6.0 |

## 3. Contrato

Se añaden tres claves opcionales por ítem:

```json
{
  "type": "post",
  "mode": "upsert",
  "status": "draft",
  "lang": "es",
  "items": [
    {
      "slug": "el-universo-freudiano-de-dali",
      "title": "El universo freudiano de Dalí",
      "content": "<p>Texto editorial…</p>",
      "excerpt": "Resumen de la exposición.",
      "categories": [2605, 2331],
      "fields": { "museum_id": 34574, "start": "2026-10-20", "end": "2027-01-24" },
      "thumbnail_id": 34412,
      "lang": "es"
    }
  ]
}
```

Reglas:

- `content` y `excerpt` son cadenas; `categories` es una lista de IDs de
  término de la taxonomía `category`.
- Presente sustituye; ausente no modifica.
- Solo se aceptan en los tipos integrados `post` y `page` (RF-9).
- `categories` por ID, sin slugs ni nombres (D7).
- Un ítem sin las tres claves se comporta exactamente como en la spec 002.

## 4. Validación y saneado

### 4.1. Claves y tipos

En `hwk_import_prepare_item()`:

- ampliar `$allowed` con `content`, `excerpt`, `categories`;
- comprobar que el tipo es `post` o `page` antes de aceptarlas;
- rechazar `content`/`excerpt` que no sean cadenas y `categories` que no sea
  una lista de enteros positivos;
- limitar el cuerpo a un máximo configurable (propuesta: 200 000 caracteres,
  alineado con el límite de la petición) y devolver un error legible si lo
  supera.

### 4.2. Saneado

- `content`: `wp_kses_post()` cuando el usuario no tiene `unfiltered_html`;
  con la capacidad, se conserva el HTML recibido (D4).
- `excerpt`: `wp_kses_post()` y recorte de espacios.
- El cuerpo y el extracto nunca se escriben en el log de auditoría ni en el
  informe; solo se registra su longitud.

### 4.3. Categorías

- Cada valor debe existir como término de `category`:
  `get_term( $id, 'category' )` y comprobar que no es `WP_Error`.
- Un término inexistente, de otra taxonomía o no entero es error de ítem.
- Los IDs repetidos se deduplican conservando el orden.
- No se crean términos ni se traducen; la app envía los IDs del idioma.
- En un sitio con Polylang, `categories` exige `lang` (de ítem o de la
  petición); sin idioma se devuelve un error para no asignar términos de otro
  idioma.
- En `update`, `categories` presente sustituye la asignación completa con
  `wp_set_post_categories( $post_id, $ids, false )`; ausente no la toca.
- En `create`, si hay categorías se asignan; si no, el post se crea sin
  categorías, como hoy.

## 5. Aplicación

### 5.1. Crear

`wp_insert_post()` recibe además:

- `post_content` si `content` está presente;
- `post_excerpt` si `excerpt` está presente.

Después de insertar, si hay `categories`, se llama a
`wp_set_post_categories()` y un fallo se reporta como error del ítem. El post
creado se conserva y el error queda visible, igual que el resto de fallos de
aplicación.

### 5.2. Actualizar

`wp_update_post()` recibe `post_content`/`post_excerpt` solo si la clave está
presente. Las categorías se sustituyen después con
`wp_set_post_categories()`. Un ítem sin claves editoriales no cambia cuerpo,
extracto ni categorías.

### 5.3. Orden y errores

1. Se valida todo el lote (incluidas categorías) antes de escribir.
2. Si hay cualquier error de validación, se devuelve 422 y no se escribe nada.
3. Durante la aplicación, un error no revierte los ítems ya escritos: el
   informe devuelve `created`/`updated`/`error` por ítem, como en la spec 002.
4. `thumbnail_id`, `translation_of`, estado, idioma y meta no cambian.

## 6. Informe y auditoría

- El informe por ítem mantiene `index`, `id`, `slug`, `action` y `errors`.
- Se añaden indicadores no sensibles: `content_length`, `excerpt_length` y
  `categories` (IDs aplicados).
- La entrada de auditoría `content_types.import_content` registra tipo, modo,
  contadores y errores, sin cuerpo ni extracto.
- El dry-run devuelve `would_create`/`would_update` y no escribe ni adjuntos
  ni términos.

## 7. Compatibilidad y casos límite

| Caso | Resultado |
|---|---|
| Ítem de la spec 002 | Igual que antes |
| Cuerpo muy grande | Error de validación, sin escritura |
| Categoría inexistente | Error de ítem, 422 en el lote |
| Categoría de otra taxonomía | Error de ítem |
| Categoría duplicada | Se deduplica |
| Actualización sin `content` | El cuerpo actual se conserva |
| Creación sin `content` | Post válido con cuerpo vacío |
| Tipo personalizado con `content` | Error |
| Usuario sin `unfiltered_html` | HTML pasado por `wp_kses_post` |
| Fallo de categorías tras crear | El post queda creado y el informe lo marca como error |

## 8. Tests

Ampliar `tests/import-smoke.php` con un tipo `post` de prueba y términos
temporales:

1. Crear un post con `content`, `excerpt`, `categories`, meta e imagen: se
   comprueban cuerpo, extracto, categorías y meta.
2. Reimportar con otro título y sin `content`/`excerpt`/`categories`: el
   título cambia y el resto se conserva.
3. Actualizar con `content` y `categories`: ambos se sustituyen.
4. Categoría inexistente y categoría de otra taxonomía: 422 y sin escritura.
5. Dry-run con contenido: no crea ni modifica nada.
6. `content` en un tipo personalizado: error.
7. Lote con un ítem inválido: no se escribe ninguno.
8. Limpieza de posts y términos temporales al final.

Añadir a `VALIDATION.md` la comprobación manual del contrato editorial.

## 9. Entrega y verificación

1. Implementar y ejecutar `wp eval-file tests/import-smoke.php` en la VM.
2. Verificar con la app 003 en staging: una exposición de prueba con cuerpo,
   extracto, dos categorías, meta e imagen.
3. Comprobar que reimportar no duplica y conserva lo omitido.
4. Comprobar que un ítem de la spec 002 sigue funcionando.
5. Subir la versión del kit a 0.6.0 y actualizar `VALIDATION.md`.

## 10. Orden de implementación

1. Contrato y validación de claves (T1).
2. Saneado y validación de categorías (T2, T3).
3. Aplicación en crear y actualizar (T4).
4. Informe, dry-run y auditoría (T5).
5. Tests de humo y documentación (T6, T7).
