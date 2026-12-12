---
estado: aprobado
actualizado: 2026-12-12
---

# Tareas 003 — Importación editorial de contenido

Orden de dependencia. Cada tarea deja la suite del kit en verde o añade sus
tests.

- [x] **T1. Contrato y validación de claves.** Añadir `content`, `excerpt` y
  `categories` a las claves permitidas, validar tipos y limitar el cuerpo.
  RF-1, RF-2, RF-8, RF-9, RF-12
  - Hecho cuando: un ítem antiguo sigue pasando, un tipo personalizado con
    campos editoriales devuelve error y un cuerpo no válido devuelve error.

- [x] **T2. Saneado de contenido y extracto.** Aplicar `wp_kses_post` salvo
  `unfiltered_html`, normalizar espacios y no volcar el cuerpo en logs.
  RF-2, RF-11
  - Hecho cuando: un usuario sin la capacidad recibe HTML saneado y la
    auditoría solo guarda longitudes.

- [x] **T3. Validación de categorías.** Comprobar que cada ID existe en
  `category`, deduplicar y rechazar términos de otra taxonomía.
  RF-3, RF-10
  - Hecho cuando: un ID inexistente devuelve 422 y un lote con un término
    inválido no escribe nada.

- [x] **T4. Aplicación en crear y actualizar.** Escribir `post_content` y
  `post_excerpt` presentes y sustituir categorías con
  `wp_set_post_categories()`.
  RF-4, RF-5, RF-6
  - Hecho cuando: crear con cuerpo, extracto y dos categorías funciona;
    actualizar sin esas claves conserva lo existente; actualizar con
    categorías las sustituye.

- [x] **T5. Informe, dry-run y auditoría.** Añadir longitudes y categorías al
  informe, mantener el 422 todo-o-nada y registrar la importación sin cuerpo.
  RF-7, RF-8, RF-11
  - Hecho cuando: el dry-run no escribe y el informe distingue creado,
    actualizado y error con campos editoriales.

- [x] **T6. Tests de humo.** Ampliar `tests/import-smoke.php` con los ocho casos
  del plan, incluida la limpieza de términos.
  RNF-5
  - Hecho cuando: `wp eval-file tests/import-smoke.php` pasa en la VM.

- [x] **T7. Documentación y versión.** Actualizar `VALIDATION.md`, el ejemplo
  de contrato y la versión a 0.6.0.
  RNF-2
  - Hecho cuando: la checklist cubre el contrato editorial y la versión
    aparece en el kit.
