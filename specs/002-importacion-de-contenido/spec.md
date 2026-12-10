---
estado: implementada
actualizado: 2026-12-10
---

# Spec 002 — Importación de contenido JSON

Estado: implementada (2026-12-10).

## 1. Contexto y objetivo

El kit ya permite definir tipos, campos y relaciones desde la UI. Falta poder
cargar contenido de forma controlada: sembrar un tipo para probar, migrar datos,
restaurar un backup o publicar la release aprobada de la app.

El objetivo es un **importador JSON validado contra el esquema del tipo**. No es
un atajo que se salta la revisión de la app: es la capa que valida y escribe.
La app puede usarlo como destino de publicación; la revisión y la aprobación
siguen en la app.

## 2. Usuarios

- **Administrador u operador:** carga un JSON desde la UI o por REST.
- **App:** envía la release aprobada al importador.
- **Desarrollador:** usa el mismo contrato para pruebas y migraciones.

## 3. Historias de usuario

- **HU-1.** Como operador, quiero cargar un JSON y ver qué se crearía,
  actualizaría o rechazaría antes de escribir.
- **HU-2.** Como operador, quiero que solo se acepten campos definidos en el
  tipo y valores válidos.
- **HU-3.** Como operador, quiero reimportar el mismo JSON sin duplicar.
- **HU-4.** Como app, quiero publicar una release aprobada con un único
  endpoint y recibir el resultado por ítem.
- **HU-5.** Como auditor, quiero saber qué se importó, cuándo y con qué
  resultado.

## 4. Definiciones

- **Ítem:** objeto JSON con un título y valores de campos del tipo.
- **Identidad:** `id` remoto, `source_id` o slug que permite actualizar en lugar
  de crear.
- **Upsert:** crear si no existe la identidad, actualizar si existe.
- **Dry-run:** validación y previsualización sin escribir.
- **Informe:** resultado por ítem: válido, creado, actualizado, omitido o error.

## 5. Requisitos funcionales

- **RF-1.** El sistema expone `POST /headless/v1/import` con `type`, `items`,
  `mode`, `dry_run`, `lang` y `status`.
- **RF-2.** CUANDO se importa, EL SISTEMA valida el tipo y solo acepta campos
  definidos en el esquema; una clave desconocida es un error.
- **RF-3.** Cada campo se valida con su definición: tipo, obligatorio, opciones
  de select, fecha, lista, booleano, entero y referencia existente.
- **RF-4.** SI un ítem no tiene identidad, ENTONCES solo se crea; actualizar o
  hacer upsert exige identidad. La identidad es `id` de WordPress o `slug`;
  `source_id` queda para una fase posterior. El título es obligatorio al crear y
  opcional al actualizar por identidad.
- **RF-5.** SI hay dos ítems o dos posts con la misma identidad, ENTONCES el
  sistema lo reporta y no duplica en silencio.
- **RF-6.** CUANDO `dry_run` es verdadero, EL SISTEMA devuelve el informe sin
  escribir nada.
- **RF-7.** CUANDO se aplica, EL SISTEMA valida todos los ítems antes de escribir.
  SI algún ítem no es válido, ENTONCES no escribe ninguno y devuelve el informe
  con estado 422.
- **RF-8.** SI la validación pasa pero una escritura falla a mitad, ENTONCES el
  informe lo marca y el resto conserva su resultado; no se oculta el fallo.
- **RF-9.** El estado por defecto es `draft`; publicar exige indicarlo y tener
  capacidad.
- **RF-10.** Cada ítem puede llevar idioma; `translation_of` permite enlazar una
  traducción cuando Polylang está activo.
- **RF-11.** La imagen destacada solo se acepta como `thumbnail_id` de un
  adjunto existente; no se descargan URLs.
- **RF-12.** El sistema exige la capacidad `import_hwk_content` y nonce, limita
  el JSON a 500 ítems y 5 MB, y registra la importación en auditoría.
- **RF-13.** Reimportar el mismo JSON con la misma identidad no duplica.
- **RF-14.** La UI ofrece «Importar contenido» separado de «Importar esquema»,
  con dry-run y vista previa.
- **RF-15.** La app puede usar este endpoint como destino de publicación de una
  release aprobada.
- **RF-16.** El sistema no ejecuta código ni escribe meta fuera del esquema.

## 6. Requisitos no funcionales

- **RNF-1.** Seguridad: capacidad, nonce, límite de tamaño, validación
  server-side y auditoría.
- **RNF-2.** Idempotencia y resultados deterministas.
- **RNF-3.** Los lotes grandes se procesan sin bloquear la interfaz; límite
  explícito por petición.
- **RNF-4.** Los errores son legibles y señalan ítem y campo.
- **RNF-5.** Sin regresiones en tipos, campos, editor, REST ni previews.
- **RNF-6.** Tests de validación, dry-run, upsert, idempotencia y permisos.
- **RNF-7.** Textos traducibles.

## 7. Casos límite

- Tipo o campo inexistente.
- Valor fuera de las opciones de un select.
- Referencia a una entidad que no existe.
- Identidad duplicada en el lote o en la base.
- Idioma ausente o no disponible.
- JSON enorme o mal formado.
- Fallo de WordPress a mitad del lote.
- Importaciones concurrentes.
- `thumbnail_id` que no es un adjunto.

## 8. Fuera de alcance

- Descargar imágenes por URL.
- Importar CSV u otros formatos.
- Crear taxonomías o términos.
- Traducciones automáticas.
- Sustituir la revisión y aprobación de la app.
- Importar ajustes, tipos o esquemas: eso ya existe.

## 9. Criterios de finalización

- Un JSON válido se previsualiza con dry-run y se aplica con informe.
- Un campo desconocido o un valor inválido se rechaza con detalle.
- Reimportar no duplica.
- La app publica una release aprobada contra el endpoint.
- La auditoría registra la importación.
- No hay escritura fuera del esquema ni ejecución de código.

## 10. Decisiones

- **D1.** Identidad `id` de WordPress o `slug`. `source_id` queda para una fase
  posterior.
- **D2.** Validación todo-o-nada: si un ítem no es válido, no se escribe nada.
  Los fallos de escritura posteriores sí son parciales y se informan.
- **D3.** Una lengua por ítem; `translation_of` permite enlazar una traducción
  cuando Polylang está activo.
- **D4.** Límite de 500 ítems y 5 MB por petición.
- **D5.** Capacidad `import_hwk_content`, concedida a administradores; la app
  usa un usuario con esa capacidad.
- **D6.** El estado por defecto es `draft`; al actualizar, el estado se conserva
  salvo que el ítem lo indique.
- **D7.** `null` en un campo borra el meta; omitirlo lo deja como estaba.
