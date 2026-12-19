---
estado: implementada
actualizado: 2026-12-19
---

# Spec 009 — Lectura pública de visitas históricas de artículos

Estado: implementada (2026-12-19). Validada en el WordPress del laboratorio;
staging y producción no se han tocado. Implementa solo la lectura de la meta
`post_views` necesaria para la spec 016 de `apa-headless`. El contador, las
tablas de analítica y el panel de editores siguen pospuestos en la spec 008.

## 1. Contexto y objetivo

`apa-headless` necesita ordenar los artículos de las páginas de categoría
principal por visitas para mostrar como máximo 12. El laboratorio conserva la
meta histórica `post_views` en `wp_postmeta`, pero no está registrada en la API
REST de WordPress y los endpoints de posts no la devuelven.

El objetivo es exponer en `headless-wp-kit` un endpoint público de solo lectura
con las visitas históricas de los posts publicados, filtrado por idioma cuando
Polylang está activo, para que el build del frontend lo consuma sin credenciales
ni acceso directo a la base de datos.

## 2. Usuarios

- **Frontend en build:** obtiene en una petición el id y las visitas de los
  posts publicados del idioma pedido.
- **Developer y QA:** validan un contrato versionado y reproducible.
- **Editor:** no necesita ninguna pantalla nueva para esta lectura.

## 3. Historias de usuario

- **HU-1.** Como build del frontend, quiero leer las visitas históricas por
  post en una petición pública para ordenar las categorías sin credenciales.
- **HU-2.** Como QA, quiero que un contrato ausente, un idioma inválido o un
  dato mal formado fallen de forma explícita.

## 4. Definiciones

- **Visita histórica:** valor numérico de la meta `post_views` de un post.
- **Post publicado:** entrada de tipo `post` con estado `publish`.
- **Visitas ausentes o no numéricas:** se normalizan a `0`.

## 5. Requisitos funcionales

- **RF-1.** EL SISTEMA expone `GET /wp-json/headless/v1/post-views` como ruta
  pública de solo lectura, sin credenciales.
- **RF-2.** SI Polylang está activo, ENTONCES la ruta declara `lang`
  obligatorio con el enum de idiomas configurados y devuelve solo los posts de
  ese idioma. Sin Polylang no declara `lang` y devuelve todos los posts.
- **RF-3.** EL SISTEMA devuelve únicamente posts de tipo `post` en estado
  `publish`; excluye borradores, privados, programados, papelera y adjuntos.
- **RF-4.** LA RESPUESTA incluye `contract` (entero `1`), `lang` y `items` con
  una entrada por post publicado del idioma pedido.
- **RF-5.** Cada entrada de `items` incluye `id` entero positivo y `views`
  entero mayor o igual que `0`, ordenadas por `id` ascendente y sin duplicados.
- **RF-6.** SI un post no tiene `post_views`, o el valor no es numérico,
  ENTONCES `views` es `0`. Un valor negativo también se normaliza a `0`.
- **RF-7.** SI `lang` es inválido o falta con Polylang, ENTONCES la API responde
  `400` antes del callback.
- **RF-8.** EL SISTEMA devuelve `Cache-Control: public, max-age=60` en la
  respuesta correcta y no modifica datos de WordPress.
- **RF-9.** `GET /wp-json/headless/v1/capabilities` anuncia el bloque
  `post_views` con `enabled`, `contract` y `endpoint`.

## 6. Requisitos no funcionales

- **RNF-1.** Compatibilidad WordPress 6.5+ y PHP 8.1+, sin dependencias nuevas
  ni librerías externas.
- **RNF-2.** Seguridad: solo lectura, sin secretos y bajo el mismo guard de
  acceso del kit que las demás rutas públicas.
- **RNF-3.** Rendimiento: una consulta de ids publicados y lectura de metadatos
  cacheada; sin escrituras ni bucles de consultas por post.
- **RNF-4.** Tests: humo en `tests/post-views-smoke.php` del contrato, filtrado
  ES/FR, orden, tipos, valores 0 y positivos, 400 y `capabilities`.

## 7. Casos límite

- Post publicado sin `post_views`: aparece con `views: 0`.
- Post con `post_views` no numérico o negativo: aparece con `views: 0`.
- Borrador, privado, papelera o adjunto con `post_views`: no aparece.
- Idioma distinto de ES o FR configurado: se filtra por el enum de Polylang.
- `lang` vacío, ausente o desconocido con Polylang: `400 rest_invalid_param`
  o `rest_missing_callback_param`.
- Sitio sin Polylang: `items` incluye todos los posts publicados y no se
  declara `lang`.

## 8. Fuera de alcance

- Incrementar o registrar visitas; crear tablas, contadores o beacons.
- Migrar `post_views` a otra tabla o borrar la meta original.
- Panel de editores, exportación CSV, informes o GeoIP (spec 008).
- Devolver títulos, URLs o cualquier campo editorial del post.
- Exponer contadores individuales en el frontend público.

## 9. Criterios de finalización

1. `GET /wp-json/headless/v1/post-views?lang=es` responde `200` con
   `contract: 1`, `lang: "es"` y `items` ordenados.
2. ES y FR devuelven conjuntos filtrados; los idiomas inválidos responden
   `400`.
3. `tests/post-views-smoke.php` imprime `POST VIEWS SMOKE OK`.
4. `capabilities` anuncia `post_views` con contrato `1` y endpoint.
5. `php -l` pasa en los archivos tocados y la suite existente del kit sigue
   pasando.
6. El endpoint se actualiza en el WordPress del laboratorio y responde por
   HTTPS. Staging y producción quedan pendientes de autorización.

## 10. Referencias

- Spec 016 de `apa-headless` — Artículos más visitados en páginas de categoría.
- Spec 008 de `headless-wp-kit` — Analítica editorial pospuesta (candidata a Pro).
- `includes/menu.php` y spec 007 — patrón de endpoint público por idioma.
