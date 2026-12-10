---
estado: aprobado
actualizado: 2026-12-10
---

# Tareas 001 — Tipos de contenido

Orden de dependencia. Cada tarea debe dejar el plugin instalable y sin errores
de sintaxis.

- [x] **T1. Módulo y feature.** Crear `includes/post-types.php`, cargarlo desde
  `headless-wp-kit.php` y añadir la feature `content_types` al perfil.
  RF-20
  - Hecho cuando: con la feature apagada el plugin se comporta igual; con ella
    encendida no hay errores y `/capabilities` anuncia la feature.

- [x] **T2. Esquema, versión y UUID.** Implementar lectura/escritura de
  `hwk_content_types`, versión, caché por petición, generación de UUID y
  normalización.
  RF-1, RF-13, RF-14c
  - Hecho cuando: el esquema vacío es válido, guardar y releer conserva UUID, y
    una versión distinta no rompe el arranque.

- [x] **T3. Validación de tipos y campos.** Reglas de slug, prefijo, reservados,
  campos obligatorios, opciones de select, destino de relación y colisiones.
  RF-1, RF-3, RF-5, RF-14
  - Hecho cuando: un tipo o campo inválido devuelve errores claros y no se
    guarda; uno válido sí.

- [x] **T4. Registro de tipos y campos.** `register_post_type` y
  `register_post_meta` desde el esquema, con supports, REST, sanitizado y auth.
  RF-2, RF-4
  - Hecho cuando: `get_post_type_object()` y `get_registered_meta_keys()`
    devuelven lo definido, y `/wp/v2/<rest_base>` responde.

- [x] **T5. Capacidad y activación.** Registrar
  `manage_hwk_content_types`, concederla a `administrator` al activar y
  comprobarla en la UI y en REST.
  RF-17
  - Hecho cuando: un administrador entra; un editor recibe 403.

- [x] **T6. Endpoint del esquema y CRUD.** `GET /headless/v1/content-types` y
  CRUD con capacidad, validación y auditoría.
  RF-13, RF-15, RF-17
  - Hecho cuando: el esquema se lee sin sesión y solo un administrador puede
    crear, editar y borrar.

- [x] **T7. Opciones del selector.** `GET /headless/v1/options` con búsqueda,
  idioma, `exact` y resumen de cada entidad.
  RF-8, RF-11, RF-12
  - Hecho cuando: busca por nombre, filtra por idioma y detecta duplicado
    exacto.

- [x] **T8. Creación de entidades con idioma.**
  `POST /headless/v1/entities` con tipo, título, campos, idioma y enlace de
  traducción.
  RF-9, RF-10, RF-11, RF-12
  - Hecho cuando: crea el post con su idioma y, si se pide, lo enlaza como
    traducción del existente.

- [x] **T9. Polylang.** Añadir los tipos a `pll_get_post_types`, resolver el
  idioma del post y las traducciones, y comprobar el caso sin Polylang.
  RF-12
  - Hecho cuando: el tipo aparece como traducible; sin Polylang todo sigue
    funcionando con el idioma por defecto.

- [x] **T10. Toolchain `wp-scripts`.** `package.json`, lockfile,
  `webpack.config.js` con entradas `admin` y `editor`, y `bin/build.sh` con
  `npm ci`, build, lint y ZIP.
  RF-19
  - Hecho cuando: `npm ci && npm run build` genera `build/` y el ZIP se instala
    sin `node_modules/` ni `src/`.

- [x] **T11. UI de administración: lista y tipo.** App React con lista de tipos,
  formulario de etiquetas, slug, supports, REST y rewrite, y guardado por REST.
  RF-1, RF-2, RF-17
  - Hecho cuando: se crea un tipo desde la UI y aparece registrado y en REST.

- [x] **T12. UI de administración: campos y relaciones.** Filas repetibles para
  campos, orden, validación, tipo de input y relación con destino.
  RF-3, RF-4, RF-5
  - Hecho cuando: se añaden campos y una relación a `post` desde la UI y se
    guardan sin tocar código.

- [x] **T13. Export/import en la UI.** Descarga del JSON, carga con validación,
  diferencias y confirmación antes de sobrescribir.
  RF-13
  - Hecho cuando: exportar e importar el mismo esquema no cambia nada; uno
    inválido se rechaza con detalle.

- [x] **T14. Editor: panel de campos.** Panel de documento con los inputs del
  esquema y guardado de meta.
  RF-7
  - Hecho cuando: editar un campo en el post lo guarda y REST lo devuelve.

- [x] **T15. Editor: selector de relación.** Combobox con búsqueda, idioma,
  debounce y estado de carga.
  RF-8, RF-12
  - Hecho cuando: encuentra un museo por nombre y lo guarda como `museum_id`.

- [x] **T16. Editor: modal completo.** Botón «Crear», modal con campos
  dinámicos, idioma de solo lectura, validación, duplicados y creación.
  RF-9, RF-10, RF-11
  - Hecho cuando: se crea un museo desde el modal, queda seleccionado y un
    duplicado en otro idioma ofrece traducción.

- [x] **T17. WP-CLI de migración.** `export-schema`, `import-schema`,
  `rename-type` y `rename-field`, con copia de filas, colisión, actualización de
  referencias, flush y restauración.
  RF-14a, RF-14b, RF-14d
  - Hecho cuando: renombrar un campo con datos conserva los valores y restaurar
    la copia devuelve el estado anterior.

- [x] **T18. Tests, humo y documentación.** PHP lint, build, instalación,
  `/capabilities`, alta de tipo y campo, relación, export/import y renombrado;
  actualizar README y versión.
  RF-19, RF-20
  - Hecho cuando: la checklist pasa en el WordPress del laboratorio y el sitio
    existente no cambia.

- [ ] **T19. Meta box clásico.** Para tipos sin editor de bloques, registrar un
  meta box con los campos del esquema (texto, select, url, fecha, entero,
  booleano, lista y referencia), con nonce y guardado saneado.
  RF-7
  - Hecho cuando: el museo muestra y guarda ciudad, país, web, tipo, rol y alias
    en el editor clásico, sin depender de Gutenberg.

