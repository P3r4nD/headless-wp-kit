---
estado: implementada
actualizado: 2026-12-10
---

# Spec 001 — Tipos de contenido en el kit

Estado: implementada (2026-12-10); pendiente T19 (meta box clásico para tipos sin editor de bloques).

## 1. Contexto y objetivo

El kit registra hoy un modelo editorial fijo (autores, secciones, temas, formatos)
y un catálogo de bloques. Todo lo que no encaja en ese modelo se resuelve con
meta suelta o con código a medida.

El sitio de Aparences necesita una entidad **museo** reutilizable: los datos del
museo se introducen una vez y la exposición solo lo selecciona. Hardcodear
«museo» en el kit convertiría el plugin en un plugin de museos y obligaría a
tocar código para el siguiente tipo de contenido.

El objetivo es que el kit ofrezca un **gestor declarativo de tipos de
contenido**: tipos, campos, relaciones, REST, editor y un modal para crear la
entidad referenciada. El museo es la primera definición, no un concepto del
kit.

## 2. Usuarios

- **Administrador del sitio:** crea tipos y campos desde wp-admin, sin código.
- **Editor:** selecciona un museo al editar una exposición y lo crea si falta.
- **Desarrollador:** consume el esquema y el contrato REST desde la app y el
  frontend.

## 3. Historias de usuario

- **HU-1.** Como administrador, quiero crear un tipo de contenido con sus
  etiquetas, soportes y REST sin tocar código.
- **HU-2.** Como administrador, quiero añadir campos a un tipo nuevo o a uno
  existente (`post`, `page`) desde la misma pantalla.
- **HU-3.** Como administrador, quiero definir una relación con otro tipo y
  decidir si es simple o múltiple.
- **HU-4.** Como editor, quiero buscar y seleccionar un museo mientras edito una
  exposición.
- **HU-5.** Como editor, quiero crear el museo que falta desde un modal, sin
  salir del post.
- **HU-6.** Como editor, quiero que el selector respete los idiomas y no me
  obligue a duplicar un museo que ya existe en otro idioma.
- **HU-7.** Como desarrollador, quiero exportar e importar el esquema y leerlo
  por REST.

## 4. Definiciones

- **Tipo de contenido:** post type registrado desde un esquema, no desde código.
- **Campo:** definición de meta (clave, tipo, input, validación).
- **Relación:** campo `post_reference` que apunta a otro tipo.
- **Esquema:** JSON versionado que describe tipos, campos y relaciones.
- **Clave:** slug del tipo o clave del campo; identifica el dato en WordPress.
- **UUID:** identificador estable de un tipo o campo, independiente de su clave.

## 5. Requisitos funcionales

- **RF-1.** El sistema permite crear un tipo desde la UI con slug, etiquetas,
  soportes, visibilidad, REST y rewrite.
- **RF-2.** CUANDO el tipo se guarda, EL SISTEMA lo registra en `init` y lo
  expone en REST con el `rest_base` elegido.
- **RF-3.** El sistema permite añadir campos a tipos nuevos y a los nativos
  `post` y `page`, con clave, etiqueta, tipo, input, obligatorio y opciones.
- **RF-4.** CUANDO un campo se guarda, EL SISTEMA lo registra como meta con
  sanitizado, autorización y `show_in_rest`.
- **RF-5.** El sistema permite definir un campo `post_reference` con tipo
  destino, simple o múltiple y filtrado por idioma.
- **RF-6.** CUANDO un post tiene una relación, EL SISTEMA expone por REST el
  resumen del destino (id, nombre, idioma y campos públicos), no solo el ID.
- **RF-7.** El editor renderiza los campos del tipo en el post: meta box o panel
  de Gutenberg según el tipo de campo.
- **RF-8.** El campo de relación se muestra como selector con búsqueda sobre el
  tipo destino.
- **RF-9.** SI la búsqueda no encuentra la entidad, ENTONCES el editor ofrece
  «Crear <singular>» y abre un modal con los campos del tipo destino, el título
  precargado y el idioma del post que se está editando. El idioma se muestra en
  solo lectura.
- **RF-10.** CUANDO se envía el modal, EL SISTEMA valida, crea la entidad por
  REST, cierra el modal y deja el nuevo ID seleccionado.
- **RF-11.** ANTES de crear, EL SISTEMA busca duplicados por nombre normalizado
  en todos los idiomas. SI existe en otro idioma, ENTONCES ofrece crear la
  traducción enlazada por Polylang en el idioma del post, no un duplicado
  suelto.
- **RF-12.** El sistema añade los tipos creados a los tipos traducibles de
  Polylang; el selector muestra el idioma y prioriza el del post.
- **RF-13.** El sistema exporta e importa el esquema como JSON versionado; la
  importación valida y pide confirmación antes de sobrescribir.
- **RF-14.** La clave del tipo y la clave del campo son de solo lectura una vez
  creadas.
- **RF-14a.** SI el tipo o el campo no tiene datos, ENTONCES el administrador
  puede corregir la clave desde la UI.
- **RF-14b.** SI ya hay datos, ENTONCES la corrección se hace por WP-CLI, con
  copia previa de las filas afectadas, comprobación de colisión y auditoría.
- **RF-14c.** Cada tipo y cada campo tienen un UUID estable, independiente de la
  clave; el esquema y los consumidores usan el UUID como referencia.
- **RF-14d.** SI la migración por WP-CLI falla, ENTONCES el esquema y los datos
  quedan como estaban y la copia se puede restaurar.
- **RF-15.** El endpoint de capacidades incluye tipos, campos, relaciones,
  `rest_base` y UUID.
- **RF-16.** CUANDO se desactiva un tipo, EL SISTEMA deja de registrarlo pero no
  borra sus posts ni sus datos.
- **RF-17.** La UI y los endpoints de tipos exigen
  `manage_hwk_content_types` y nonce, y sanean toda la entrada. La capacidad se
  concede a `administrator` al activar el kit y no se concede a editores.
- **RF-18.** El sistema no ejecuta código procedente del esquema: los inputs
  están limitados a tipos conocidos.
- **RF-19.** El build con `wp-scripts` genera los assets de administración y
  editor; el ZIP incluye `build/` y excluye `node_modules/` y `src/`.
- **RF-20.** Si la funcionalidad no está activada, el kit mantiene el
  comportamiento actual.

## 6. Requisitos no funcionales

- **RNF-1.** Seguridad: capacidad, nonce, sanitizado y autorización REST; sin
  ejecución de código desde la UI.
- **RNF-2.** Compatibilidad con WordPress 6.5+, PHP 8.1+ y Polylang opcional.
- **RNF-3.** El esquema se cachea; no se consulta la base en cada petición.
- **RNF-4.** El build es reproducible: `npm ci`, lockfile y salida determinista.
- **RNF-5.** Sin regresiones en perfiles, bloques, preview, redirecciones ni
  auditoría existentes.
- **RNF-6.** La UI y el modal son accesibles por teclado y con etiquetas.
- **RNF-7.** Los textos son traducibles.
- **RNF-8.** El esquema es versionado; cualquier migración es explícita.
- **RNF-9.** El UUID de un tipo o campo no cambia nunca; la clave solo cambia
  por el procedimiento de corrección.
- **RNF-10.** La copia previa de las filas afectadas se guarda fuera de la base
  y se puede restaurar.

## 7. Casos límite

- Slug o clave de campo duplicados o reservados.
- Tipo destino borrado o desactivado.
- Importación con versión desconocida o tipo de campo no soportado.
- Museo duplicado en otro idioma.
- Usuario sin permiso para crear el tipo destino.
- Polylang desactivado.
- Tipo con posts al desactivarse.
- Relación a un tipo sin REST.
- Corrección de clave sin datos.
- Colisión de clave durante la migración por WP-CLI.
- Copia previa y restauración tras un fallo.
- Cambio de clave con datos: solo por WP-CLI, nunca desde la UI.
- Clave usada por la app o por el frontend: el contrato cambia y hay que
  reconstruir el cliente.

## 8. Fuera de alcance

- Un constructor CMS completo sin código.
- Taxonomías creadas desde la UI (v1).
- Tipos jerárquicos, capacidades personalizadas y repeaters complejos.
- Renderizado público de los tipos: eso es del sitio.
- Migración o importación de datos: eso es de la app.
- Página pública de museo.

## 9. Criterios de finalización

- Se crea el tipo museo desde la UI y se añade `museum_id` a `post`.
- La UI de tipos exige `manage_hwk_content_types`; un editor no puede entrar.
- Un editor selecciona un museo y crea uno nuevo desde el modal.
- El modal muestra y usa el idioma del post que se edita.
- El duplicado en otro idioma se detecta y se ofrece crear la traducción.
- REST devuelve el esquema y el resumen de la relación.
- Export/import hacen ida y vuelta.
- La clave queda bloqueada; sin datos se corrige desde la UI.
- Con datos se renombra por WP-CLI, con copia y restauración probada.
- El UUID se mantiene después del renombrado.
- Polylang funciona con y sin el plugin.
- El ZIP con `build/` se instala y el sitio existente no cambia.

## 10. Decisiones

- **D1.** Capacidad dedicada `manage_hwk_content_types`, concedida a
  `administrator`; no se concede a editores.
- **D2.** El modal crea la entidad en el idioma del post que se edita. Si existe
  en otro idioma, ofrece crear la traducción enlazada, no un duplicado.
- **D3.** El tipo museo de v1 es `public: false`: se edita en wp-admin, se lee
  por REST y enlaza a su web externa. No tiene página pública. Es una decisión
  de la definición del perfil, no del kit; el kit soporta ambos casos.
