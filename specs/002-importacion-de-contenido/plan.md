---
estado: aprobado
actualizado: 2026-12-10
---

# Plan 002 — Importación de contenido JSON

## 1. Alcance

Implementa la spec 002: `POST /headless/v1/import` con validación estricta,
identidad por `id` o slug, dry-run, prevalidación todo-o-nada e informe por
ítem. La app lo usa como destino de publicación; la UI lo ofrece como
«Importar contenido».

## 2. Archivos y responsabilidades

| Archivo | Responsabilidad |
|---|---|
| `includes/import.php` | Ruta, capacidad, validación, dry-run, aplicación e informe |
| `includes/post-types.php` | Concesión de `import_hwk_content` |
| `assets/src/admin/index.jsx` | Botón y modal «Importar contenido» |
| `tests/import-smoke.php` | Humo de validación, dry-run, upsert, errores y permisos |
| `VALIDATION.md` | Checklist de la importación |

## 3. Contrato

```text
POST /headless/v1/import
Authorization: Basic <usuario con import_hwk_content>:<app password>

{
  "type": "museum",
  "mode": "upsert",          // create | update | upsert
  "dry_run": false,
  "status": "draft",         // draft | publish
  "lang": "es",              // opcional; cada ítem puede sobreescribirlo
  "items": [
    {
      "id": 123,             // identidad WordPress, opcional
      "slug": "musee-orsay", // identidad alternativa
      "title": "Musée d'Orsay",
      "status": "draft",     // opcional por ítem
      "lang": "fr",
      "thumbnail_id": 45,     // adjunto existente, opcional
      "translation_of": 12,   // opcional
      "fields": {
        "city": "París",
        "country": "FR",
        "website": "https://www.musee-orsay.fr"
      }
    }
  ]
}
```

Respuesta:

```text
{
  "type": "museum",
  "dry_run": true,
  "counts": { "create": 1, "update": 0, "error": 0 },
  "items": [
    { "index": 0, "id": null, "slug": "musee-orsay",
      "action": "would_create", "errors": [] }
  ]
}
```

- Validación inválida: `422` con el informe y sin escrituras.
- Aplicación con fallo de escritura: `200` con `errors` por ítem.

## 4. Validación

- `type` resuelto por clave local, slug o UUID.
- Solo campos definidos; una clave desconocida es error.
- Título obligatorio al crear; opcional al actualizar.
- Campos: texto, textarea, url, select, fecha, entero, booleano, lista y
  referencia; se usa `hwk_content_types_sanitize_value`.
- `select`: valor dentro de las opciones.
- `date`: `YYYY-MM-DD` válida.
- `post_reference`: el destino existe y es del tipo esperado; múltiple, cada ID.
- `thumbnail_id`: adjunto existente.
- Identidad: `id` o `slug`; si vienen los dos, deben apuntar al mismo post.
- Duplicados de identidad en el lote: error.
- `mode=create` con identidad existente: error.
- `mode=update` sin identidad o sin post: error.
- `null` borra el meta; ausente lo deja.
- Límites: 500 ítems y 5 MB.

## 5. Aplicación

1. Prevalidar todos los ítems y preparar `accion`, `id` y meta saneado.
2. Si hay errores, devolver 422 sin escribir.
3. Si `dry_run`, devolver el informe.
4. Crear o actualizar:
   - crear: `wp_insert_post` con tipo, título, estado y meta;
   - actualizar: título/estado solo si vienen; meta solo de los campos enviados;
   - `null` usa `delete_post_meta`;
   - `thumbnail_id` usa `set_post_thumbnail` o `delete_post_thumbnail` con 0.
5. Idioma con Polylang; `translation_of` enlaza la traducción.
6. Informe por ítem y auditoría `content_types.import_content`.

## 6. Capacidad

- `import_hwk_content`, concedida a `administrator` en la activación y en
  `admin_init` cuando la feature está activa.
- La app usa un usuario con esa capacidad; nunca `manage_hwk_content_types`
  para publicar.

## 7. UI

- Botón «Importar contenido» en el editor de un tipo y en los campos de
  `post`/`page`.
- Modal con JSON o archivo, modo, estado, dry-run y tabla de informe.
- Primero dry-run; aplicar solo tras una validación correcta.

## 8. Tests

```bash
wp eval-file tests/import-smoke.php
wp eval-file tests/post-types-rest-smoke.php
```

Casos: dry-run sin escrituras, alta, upsert por slug, actualización de meta,
campo desconocido, select inválido, referencia inexistente, `create` duplicado,
`update` inexistente, límite de ítems, usuario sin capacidad y limpieza.

## 9. Cobertura de requisitos

| RF | Dónde |
|---|---|
| RF-1, RF-2, RF-3 | Ruta y validación |
| RF-4, RF-5 | Identidad y duplicados |
| RF-6 | Dry-run |
| RF-7, RF-8 | Prevalidación e informe |
| RF-9 | Estado |
| RF-10 | Idioma y traducción |
| RF-11 | `thumbnail_id` |
| RF-12 | Capacidad, límites, auditoría |
| RF-13 | Idempotencia |
| RF-14 | Modal de la UI |
| RF-15 | Cliente de la app |
| RF-16 | Sin meta fuera del esquema |
