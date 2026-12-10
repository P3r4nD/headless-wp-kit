---
estado: aprobado
actualizado: 2026-12-10
---

# Plan 001 — Tipos de contenido

## 1. Alcance

Implementa la spec 001: un registro declarativo de tipos, campos y relaciones
en el kit, con UI de administración, selector con modal en el editor, REST,
export/import, UUID estables y corrección de claves sin datos o por WP-CLI.

## 2. Archivos y responsabilidades

| Archivo | Responsabilidad |
|---|---|
| `includes/post-types.php` | Esquema, validación, UUID, registro de tipos y campos, REST, Polylang, caché |
| `includes/post-types-admin.php` | Menú, páginas, REST de administración, export/import, capacidad |
| `includes/post-types-cli.php` | Comandos WP-CLI de exportación, importación y renombrado |
| `assets/src/admin/index.jsx` | UI React de tipos y campos |
| `assets/src/editor/index.jsx` | Panel de campos, selector de relación y modal |
| `assets/build/` | Salida de `wp-scripts` incluida en el ZIP |
| `package.json`, `package-lock.json`, `webpack.config.js` | Toolchain de build |
| `profiles/content-types.php` | Perfil que activa la feature `content_types` |
| `headless-wp-kit.php` | Carga del módulo y versión |
| `bin/build.sh` | `npm ci`, `npm run build`, PHP lint y ZIP |

## 3. Esquema

Se guarda en la opción `hwk_content_types`, sin autoload y con una versión:

```json
{
  "version": 1,
  "types": {
    "museum": {
      "id": "uuid",
      "slug": "hwk_museum",
      "labels": { "name": "Museos", "singular_name": "Museo" },
      "args": { "public": false, "show_in_rest": true, "rest_base": "museums" },
      "fields": {
        "city": {
          "id": "uuid",
          "type": "string",
          "input": "text",
          "label": "Ciudad",
          "required": true
        }
      }
    }
  },
  "fields": {
    "post": {
      "museum_id": {
        "id": "uuid",
        "type": "integer",
        "input": "post_reference",
        "post_type": "museum",
        "label": "Museo"
      }
    }
  }
}
```

Reglas:

- `id` se genera con `wp_generate_uuid4()` y no cambia.
- `slug` y clave de campo se validan con `sanitize_key`, prefijo `hwk_` para
  tipos y longitud máxima.
- El esquema se cachea en una variable estática por petición y se invalida al
  guardar.
- La versión sube con cada cambio estructural.

Funciones puras (sin WordPress, testeables):

```text
validate_type(type, existing) -> errores
validate_field(field, existing) -> errores
normalize_schema(input) -> esquema saneado
```

## 4. Registro

- `init` prioridad 5: `register_post_type()` de cada tipo activo.
- `init` prioridad 6: `register_post_meta()` de cada campo, con `show_in_rest`,
  `sanitize_callback` y `auth_callback`.
- `rest_api_init`: campos REST de relación y endpoints propios.
- `pll_get_post_types`: añade los tipos creados a Polylang.
- `hwk_activate`: concede `manage_hwk_content_types` a `administrator`.

## 5. REST

| Endpoint | Uso | Permiso |
|---|---|---|
| `GET /headless/v1/content-types` | Esquema público para app y frontend | Lectura |
| `GET/POST/PUT/DELETE /headless/v1/content-types/{id}` | CRUD del esquema | `manage_hwk_content_types` |
| `GET /headless/v1/options?post_type=&search=&lang=&exact=` | Opciones del selector | `edit_posts` |
| `POST /headless/v1/entities` | Crea una entidad con idioma y traducción | Capacidad del tipo |
| `GET /wp/v2/<rest_base>` | CRUD estándar del tipo | Capacidad del tipo |

`POST /headless/v1/entities` recibe `type`, `title`, `fields` y `lang`. Crea el
post, asigna idioma y, si se pide, enlaza la traducción con
`pll_save_post_translations`.

## 6. Editor

- Panel de documento por tipo con los campos del esquema.
- Campo `post_reference` como `ComboboxControl` con búsqueda contra
  `/headless/v1/options`.
- Cada opción muestra nombre, ciudad y etiqueta de idioma.
- Botón «Crear <singular>» cuando no hay coincidencia exacta.
- Modal con los campos del tipo destino, título precargado e idioma del post en
  solo lectura.
- Antes de crear, consulta duplicados con `exact=1`; si existe en otro idioma,
  muestra «Ya existe» y ofrece crear la traducción.
- Al guardar, crea por `POST /headless/v1/entities`, cierra el modal y
  selecciona el ID.
- Pendiente T19: los tipos sin `editor` usan el editor clásico; hace falta un
  meta box con los mismos campos.

## 7. Administración

- Página «Headless Kit → Tipos de contenido».
- App React montada en un contenedor; consume el REST de administración.
- Lista de tipos; formulario con etiquetas, slug, supports, REST, rewrite.
- Constructor de campos con filas repetibles, validación y orden.
- Relaciones con tipo destino y simple/múltiple.
- Exportar descarga el JSON; importar valida, muestra diferencias y pide
  confirmación.
- Slug y clave se muestran como texto cuando ya existen datos.
- Sin datos, se permite corregir la clave desde el mismo formulario.

## 8. WP-CLI

```bash
wp hwk export-schema --file=schema.json
wp hwk import-schema --file=schema.json --yes
wp hwk rename-type <old> <new> --yes
wp hwk rename-field <post_type> <old> <new> --yes
```

Renombrado con datos:

1. Comprueba colisión.
2. Exporta a `uploads/hwk-migrations/<timestamp>.json` las filas afectadas.
3. Actualiza `wp_posts.post_type` o `wp_postmeta.meta_key`.
4. Actualiza el esquema, las relaciones y Polylang.
5. Flush de rewrite y auditoría.
6. Si falla, restaura la copia.

## 9. Build

- `package.json` con `@wordpress/scripts` como devDependency.
- `webpack.config.js` extiende la configuración oficial con dos entradas:
  `admin` y `editor`.
- `bin/build.sh` ejecuta `npm ci`, `npm run build`, `php -l` y crea el ZIP con
  `build/`, sin `node_modules/` ni `src/`.

## 10. Decisiones

- **UUID estable** en tipos y campos: los consumidores referencian el UUID.
- **Clave bloqueada**; sin datos se corrige en la UI, con datos solo por CLI.
- **Sin asistente de renombrado en la UI** en v1.
- **`wp-scripts`** para la UI; alternativa descartada: JavaScript plano, más
  frágil para formularios y modal.
- **Capacidad dedicada** `manage_hwk_content_types`.
- **Museo no público** en v1: decisión del perfil, no del kit.

## 11. Estrategia de tests

```bash
# Sintaxis
for f in headless-wp-kit.php includes/*.php; do php -l "$f"; done

# Build
npm ci && npm run build

# Instalación y humo en el laboratorio
bash bin/build.sh
# instalar ZIP, comprobar /wp-json/headless/v1/content-types

# Humo funcional con WP-CLI
wp hwk export-schema --file=/tmp/schema.json
wp hwk import-schema --file=/tmp/schema.json --yes
wp eval 'var_dump( get_post_type_object("hwk_museum") !== null );'
```

Casos: esquema vacío, tipo duplicado, campo duplicado, importación inválida,
renombrado sin datos, renombrado con datos y restauración, Polylang on/off.

## 12. Cobertura de requisitos

| RF | Dónde |
|---|---|
| RF-1, RF-2 | `post-types.php`, registro |
| RF-3, RF-4 | Esquema, `register_post_meta` |
| RF-5, RF-6 | `post_reference`, campo REST |
| RF-7, RF-8 | `src/editor/index.jsx` |
| RF-9, RF-10, RF-11 | Modal y `POST /headless/v1/entities` |
| RF-12 | Polylang |
| RF-13 | Export/import |
| RF-14 a 14d | Claves, UUID, CLI |
| RF-15 | `capabilities` |
| RF-16 | Desactivar sin borrar |
| RF-17, RF-18 | Capacidad, validación, inputs |
| RF-19 | `wp-scripts` y ZIP |
| RF-20 | Feature opt-in |
