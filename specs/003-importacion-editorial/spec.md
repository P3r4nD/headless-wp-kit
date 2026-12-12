---
estado: implementada
actualizado: 2026-12-12
---

# Spec 003 — Importación editorial de contenido

Estado: implementada (2026-12-12). Humo en el WordPress local: `IMPORT SMOKE OK` con contenido, extracto, categorías, saneado y compatibilidad.

## 1. Contexto y objetivo

El importador de la spec 002 crea y actualiza ítems con título, slug, estado,
meta del esquema, imagen destacada, idioma y traducción. No puede escribir el
cuerpo, el extracto ni asignar categorías.

Eso basta para museos, pero no para publicar una entrada editorial completa
—por ejemplo, una exposición—: sin categoría no aparece en el archivo ni en el
bloque del sitio, y sin cuerpo ni extracto la ficha queda vacía.

El objetivo es ampliar el contrato de importación con los campos editoriales
mínimos, manteniendo la validación, el dry-run y la idempotencia.

## 2. Usuarios

- **App:** publica una release aprobada con cuerpo, extracto, categorías e imagen.
- **Operador:** importa contenido editorial desde la UI o por REST.
- **Editor:** revisa el resultado en WordPress.
- **Auditor:** comprueba qué se escribió y con qué resultado.

## 3. Historias de usuario

- **HU-1.** Como app, quiero publicar una exposición con cuerpo, extracto,
  categorías e imagen en una sola petición.
- **HU-2.** Como operador, quiero que una categoría o un contenido inválido se
  rechace antes de escribir nada.
- **HU-3.** Como editor, quiero reimportar la misma entrada sin duplicarla.
- **HU-4.** Como auditor, quiero un informe por ítem y un registro de la
  importación.

## 4. Definiciones

- **Campos editoriales:** `content`, `excerpt` y `categories`.
- **Categoría:** término existente de la taxonomía `category`, identificado por
  su ID de término.
- **Compatibilidad:** un ítem sin campos editoriales se comporta como en la
  spec 002.

## 5. Requisitos funcionales

- **RF-1.** El sistema acepta `content`, `excerpt` y `categories` en cada ítem,
  además de las claves actuales.
- **RF-2.** SI un ítem incluye `content` o `excerpt`, ENTONCES el sistema los
  sanea como contenido editorial; solo admite HTML sin filtrar cuando el usuario
  tiene `unfiltered_html`.
- **RF-3.** SI un ítem incluye `categories`, ENTONCES cada valor debe ser un ID
  de término existente de la taxonomía `category`; un término inexistente o de
  otra taxonomía es un error.
- **RF-4.** CUANDO se crea un ítem con `categories`, EL SISTEMA le asigna esas
  categorías; si no las trae, conserva el comportamiento anterior.
- **RF-5.** CUANDO se actualiza un ítem con `categories`, EL SISTEMA sustituye
  la asignación; si no las trae, no la modifica.
- **RF-6.** CUANDO se actualiza un ítem con `content` o `excerpt`, EL SISTEMA
  los sustituye; si no los trae, no los modifica.
- **RF-7.** El dry-run y la validación todo-o-nada incluyen los campos
  editoriales: si uno es inválido, no se escribe ningún ítem.
- **RF-8.** La identidad (`id` o slug), los duplicados, los límites y el informe
  por ítem no cambian.
- **RF-9.** Los campos editoriales solo se aceptan en los tipos integrados
  `post` y `page`; en un tipo personalizado son un error.
- **RF-10.** El sistema no crea términos ni traduce categorías: la app envía los
  IDs del idioma correcto.
- **RF-10a.** En un sitio con Polylang, un ítem con `categories` debe declarar
  `lang`; sin idioma se rechaza para no asignar términos de otro idioma.
- **RF-11.** La importación sigue exigiendo la capacidad y registra el resultado
  en auditoría, sin volcar el cuerpo en los logs.
- **RF-12.** Un ítem antiguo sin campos editoriales sigue funcionando igual.

## 6. Requisitos no funcionales

- **RNF-1.** Seguridad: capacidad, nonce, saneado, límites y auditoría.
- **RNF-2.** Compatibilidad hacia atrás con la spec 002.
- **RNF-3.** Idempotencia y resultados deterministas.
- **RNF-4.** Errores legibles por ítem y campo.
- **RNF-5.** Tests de validación, saneado, categorías, dry-run, actualización y
  compatibilidad.

## 7. Casos límite

- Categoría inexistente, duplicada o de otra taxonomía.
- Categoría de otro idioma.
- Categorías sin `lang` en un sitio multilingüe.
- Cuerpo muy grande o HTML no permitido.
- Actualización sin cuerpo: no se borra.
- Creación sin cuerpo: entrada válida, cuerpo vacío.
- Tipo personalizado con campos editoriales.
- Usuario sin `unfiltered_html`.
- Fallo de escritura a mitad del lote.

## 8. Fuera de alcance

- Descargar imágenes por URL.
- Crear o traducir términos.
- Etiquetas, autores, fecha de publicación programada.
- Revisiones o autosave.
- Traducciones automáticas.
- Sustituir la revisión y aprobación de la app.

## 9. Criterios de finalización

- Una exposición se crea con título, cuerpo, extracto, categorías, meta e
  imagen en una sola petición.
- Una categoría inválida devuelve 422 y no escribe nada.
- Reimportar no duplica y actualiza sin borrar lo omitido.
- Un ítem de la spec 002 sigue funcionando.
- La suite del kit pasa.

## 10. Dudas abiertas

Ninguna. Resueltas en las decisiones D7–D9.

## 11. Decisiones

- **D1.** `categories` por ID de término, no por slug.
- **D2.** Campos editoriales solo para `post` y `page`.
- **D3.** Presente sustituye; ausente no modifica.
- **D4.** Saneado con `wp_kses_post` salvo `unfiltered_html`.
- **D5.** Sin creación ni traducción automática de términos.
- **D6.** Contrato retrocompatible.
- **D7.** `categories` solo acepta IDs de término; la app resuelve el slug al
  ID del idioma correcto.
- **D8.** `tags` queda fuera de v1.
- **D9.** Los campos editoriales solo se aceptan en `post` y `page`.
