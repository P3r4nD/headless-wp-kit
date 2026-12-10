---
estado: aprobado
actualizado: 2026-12-10
---

# Tareas 002 — Importación de contenido JSON

- [x] **T1. Capacidad y ruta.** Añadir `import_hwk_content`, concederla a
  administradores y registrar `POST /headless/v1/import` con límites.
  RF-1, RF-12
  - Hecho cuando: la ruta responde 403 sin capacidad y el administrador la ve.

- [x] **T2. Validación de ítems.** Resolver tipo, identidad, campos, título,
  select, fecha, referencias, lista y `thumbnail_id`.
  RF-2, RF-3, RF-4, RF-11, RF-16
  - Hecho cuando: un campo desconocido, un select inválido y una referencia
    inexistente devuelven error con ítem y campo.

- [x] **T3. Prevalidación y dry-run.** Validar todo el lote, devolver 422 sin
  escribir si falla y generar el informe de dry-run.
  RF-6, RF-7
  - Hecho cuando: un lote con un ítem inválido no crea ni actualiza nada y el
    dry-run no escribe.

- [x] **T4. Aplicación.** Crear, actualizar y upsert con meta saneado,
  `null` para borrar, estado, idioma y `translation_of`.
  RF-7, RF-8, RF-9, RF-10, RF-13
  - Hecho cuando: el upsert por slug no duplica, el estado se conserva al
    actualizar y el meta ausente no se borra.

- [x] **T5. Informe y auditoría.** Contadores, resultado por ítem y entrada
  `content_types.import_content`.
  RF-8, RF-12
  - Hecho cuando: el informe distingue creado, actualizado, omitido y error, y
    queda auditado.

- [x] **T6. UI de importación.** Botón «Importar contenido» y modal con JSON,
  modo, estado, dry-run y tabla de informe.
  RF-14
  - Hecho cuando: se previsualiza un JSON y se aplica solo si la validación
    pasa.

- [x] **T7. Tests y documentación.** Humo de importación, checklist en
  `VALIDATION.md` y versión.
  RF-15
  - Hecho cuando: el humo pasa y la app puede publicar contra la ruta.
