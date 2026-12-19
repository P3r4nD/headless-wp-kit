---
estado: borrador
actualizado: 2026-12-19
---

# Spec 008 — Analítica editorial y ranking por visitas (candidata a Pro)

Estado: borrador (2026-12-19). **Aparcada**: pospuesta hasta terminar la web;
no implementar todavía. Candidata a módulo de la versión Pro de
`headless-wp-kit`, no forma parte del núcleo obligatorio. La lectura mínima de
`post_views` necesaria para el ranking actual se implementa aparte en la spec
009 del kit; esta spec conserva el contador, las tablas, el panel y GeoIP.

## 1. Contexto y objetivo

Aparences necesita ordenar los artículos de las páginas de categoría por
visitados para mostrar solo 12 en cada una (spec 016 de `apa-headless`).
Actualmente no hay un contador activo: en el WordPress del laboratorio existe
la meta `post_views`, pero solo se lee en el tema
(`harrison-child/functions.php`, `get_must_viewed_posts()` / shortcode
`must_viewed`); no se ha encontrado código que la incremente. Los datos parecen
una instantánea histórica importada de producción y están congelados en 2023.

El objetivo del módulo es doble:

1. Registrar visitas de artículos de forma agregada, sin cookies ni datos
   personales, y exponer un ranking en build para el frontend.
2. Ofrecer a los editores una pantalla básica de estadísticas en el admin de
   WordPress.

La línea base `post_views` se conserva como histórico. El propietario ha
decidido posponer la implementación hasta terminar la web y estudiarla como
posible módulo Pro del kit. El servidor dispone de GeoIP, que podría usarse
para estadísticas agregadas de país/región si se aprueba al retomar.

## 2. Datos actuales observados en el laboratorio

- `wp_postmeta` tiene 13 032 filas con `meta_key = post_views`: 971 posts
  publicados, 1 privado, 1 en papelera y 12 059 adjuntos (`attachment`).
- Valores numéricos entre 1 y 24 283, sin valores vacíos ni no numéricos.
- Cobertura de los 1 168 posts publicados ES/FR:
  - ES: 482 de 582 con dato (100 sin dato).
  - FR: 489 de 586 con dato (97 sin dato).
- Los posts con dato tienen fechas de publicación hasta 2023-07-17; los posts
  ES sin dato llegan hasta 2026-11-23.
- No hay plugin de analítica activo ni tablas de métricas en el laboratorio;
  quedan opciones residuales de MonsterInsights en `wp_options`.

## 3. Usuarios

- **Editor y administrador:** consulta estadísticas básicas de sus artículos
  en el admin sin salir de WordPress.
- **Frontend en build:** lee el ranking por contrato público y sin credenciales.
- **Developer y QA:** verifica registro, migración, privacidad, contrato y
  rendimiento con pruebas reproducibles.

## 4. Definiciones

- **Visita histórica:** valor existente en `post_views` antes de activar el
  módulo.
- **Visita medida:** incremento registrado por el módulo tras la activación.
- **Visita agregada:** conteo sin identificación personal; no se guardan IP ni
  User-Agent.
- **Deduplicación temporal:** supresión de repeticiones del mismo visitante y
  post durante una ventana corta mediante un hash temporal, no persistente.
- **GeoIP agregado:** país o región derivados en el momento del registro y
  sumados por día y post, sin guardar IP ni ubicación exacta.

## 5. Requisitos funcionales

- **RF-1.** El módulo es opcional y activable por perfil o ajuste; si está
  desactivado, el kit no crea tablas ni expone endpoints ni altera el núcleo.
- **RF-2.** EL SISTEMA crea de forma idempotente una tabla diaria por post/fecha
  e idioma y una tabla de totales por post con histórico, medido y última
  visita.
- **RF-3.** La migración inicial copia `post_views` de los posts publicados a
  `legacy_views` sin borrar ni modificar la meta antigua y sin migrar adjuntos.
- **RF-4.** EL SISTEMA expone un endpoint público de registro que acepta solo
  el id del post, valida que sea un `post` publicado y rechaza el resto.
- **RF-5.** El registro ignora bots conocidos, respeta el límite de peticiones
  y deduplica por post y visitante durante unos 30 minutos sin almacenar IP ni
  User-Agent.
- **RF-6.** El registro incrementa de forma atómica la fila diaria y el total
  del post; un fallo de escritura no deja contadores descuadrados.
- **RF-7.** EL SISTEMA expone un endpoint público de lectura con contrato
  versionado que devuelve, por post publicado y filtrado por idioma, al menos
  `id`, `legacy`, `tracked`, `total`, `last_30d` y `last_viewed_at`.
- **RF-8.** EL SISTEMA expone en `capabilities` la información del módulo y su
  versión de contrato cuando está activo.
- **RF-9.** EL SISTEMA añade una pantalla de estadísticas en el admin visible
  para Editores y Administradores (`edit_others_posts`, no autores), con
  resumen de 7, 30 y 90 días, top de artículos y separación explícita entre
  histórico importado y visitas medidas desde la activación.
- **RF-10.** LA PANTALLA permite filtrar por idioma y, en una fase posterior,
  por categoría y exportar CSV sin librerías externas.
- **RF-11.** SI GeoIP está disponible y se activa, EL SISTEMA agrega país o
  región por día y post sin guardar IP ni ubicación exacta.
- **RF-12.** La escritura de cada visita no actualiza `postmeta`; los totales
  viven en las tablas del módulo.

## 6. Requisitos no funcionales

- **RNF-1.** Compatibilidad WordPress 6.5+, PHP 8.1+, sin dependencias externas
  ni credenciales para los endpoints públicos de registro y lectura.
- **RNF-2.** Privacidad: sin cookies, sin perfilado, sin IP almacenada; solo
  agregados. El uso de GeoIP requiere revisión de privacidad.
- **RNF-3.** Rendimiento: una visita produce como máximo dos upserts atómicos y
  las consultas de ranking usan índices; el panel admin pagina o limita
  resultados.
- **RNF-4.** Reversibilidad: desactivar el módulo elimina rutas y pantalla sin
  borrar datos automáticamente; la meta `post_views` queda intacta.
- **RNF-5.** Tests: humo de migración, registro, deduplicación, contrato,
  permisos del panel y casos límite; la suite del kit sigue pasando.
- **RNF-6.** `capabilities` no expone datos sensibles ni permite escritura por
  usuarios sin permiso.

## 7. Casos límite

- Post publicado sin `post_views`: histórico 0.
- Post borrador, privado, papelera, revisión o adjunto: no se registra ni se
  devuelve en el ranking.
- Petición sin `post_id`, con id inexistente o con post no publicado: 400/404
  según corresponda, sin escritura.
- Repetición del mismo visitante en menos de 30 minutos: no suma.
- Bots o ráfagas automatizadas: no inflan el contador.
- Artículo traducido: cada idioma conserva su propio post y sus visitas.
- Reinicio de tablas o migración repetida: no duplica el histórico.
- Preview o entorno de pruebas: no envían visitas al contador de producción.

## 8. Propuesta técnica (no aprobada)

Nombres provisionales; se concretarán en el plan cuando se retome.

### Tablas

- `wp_hwk_post_views_daily`: `post_id`, `view_date`, `lang`, `views`, clave
  primaria compuesta (`post_id`, `view_date`) e índice por fecha.
- `wp_hwk_post_views_totals`: `post_id`, `lang`, `legacy_views`,
  `tracked_views`, `last_viewed_at`.

### Endpoints

- `POST /wp-json/headless/v1/view` con `post_id`, pensado para
  `navigator.sendBeacon` con cuerpo de formulario.
- `GET /wp-json/headless/v1/post-views?contract=1&lang=es`, con contrato
  versionado y respuesta cacheable de solo lectura.
- `capabilities` anuncia el módulo, sus contratos y si está activo.

### Panel de editores

- Nueva pantalla en el admin con capacidad `edit_others_posts`.
- Resumen de visitas de 7/30/90 días, top de artículos con enlace a edición,
  categoría, idioma, visitas del periodo, total histórico, total medido y última
  visita; filtro de idioma; aviso visible de la naturaleza del histórico.
- HTML y CSS nativos; sin Chart.js ni librerías externas. CSV y filtro por
  categoría en una fase posterior.

### Integración con el frontend

- El frontend envía un beacon tras un tiempo de visibilidad, respetando
  `prerender` y `DoNotTrack`; desactivado en previews y mocks.
- El build lee el ranking en paralelo con categorías, posts y menú, valida el
  contrato y separa los recuentos totales de los artículos listados.
- El ranking inicial suma histórico y medido. El frontend se actualiza en cada
  rebuild; el panel del admin es tiempo real.

### Fases al retomar

1. Aprobar la spec 016 de `apa-headless` y el alcance Pro de esta spec.
2. Implementar tablas, migración, registro, contrato y tests del kit.
3. Implementar el panel de editores y verificar permisos.
4. Integrar el beacon y la selección de 12 artículos en `apa-headless`.
5. Valorar GeoIP agregado, mínimo privilegio y aviso de privacidad.
6. Probar en laboratorio, staging y, con aprobación, producción.

## 9. Fuera de alcance

- Analítica de audiencia completa, embudos, campañas, CMP o AdSense (D-13).
- Identificar usuarios, almacenar IP, User-Agent o geolocalización exacta.
- Publicar contadores individuales en el frontend.
- Un panel de métricas para autores u otros roles sin `edit_others_posts`.
- Implementar el módulo mientras la web no esté terminada.

## 10. Criterios de finalización (al retomar)

1. Decisión humana documentada sobre alcance Pro, licenciamiento y privacidad.
2. Migración verificada contra los datos de laboratorio sin perder ni duplicar
   históricos.
3. Endpoints con contrato validado, tests de humo y sin escritura anónima
   descontrolada.
4. Panel visible para Editor/Administrador y denegado para otros roles.
5. Ranking consumido por `apa-headless` y preview verificada con la spec 016.
6. Validación en staging y aprobación expresa antes de producción.

## 11. Dudas abiertas

- `[NECESITA ACLARACIÓN]` ¿El módulo se comercializa en una versión Pro del
  kit? ¿Qué alcance incluye: ranking, panel, CSV, GeoIP?
- `[NECESITA ACLARACIÓN]` ¿Contamos páginas vistas brutas o visitas deduplicadas
  por 30 minutos?
- `[NECESITA ACLARACIÓN]` ¿Se usa GeoIP desde el primer momento o en una fase
  posterior? ¿Qué política de privacidad necesita?
- `[NECESITA ACLARACIÓN]` ¿El ranking del frontend usa histórico más medido o
  últimos 30 días? ¿Cuándo se haría el cambio?
- `[NECESITA ACLARACIÓN]` ¿Cada cuánto se reconstruye el frontend para refrescar
  el ranking?
- `[NECESITA ACLARACIÓN]` ¿Cómo se llama el endpoint de lectura en el contrato
  definitivo y qué campos expone?
- `[NECESITA ACLARACIÓN]` ¿El panel debe estar también disponible para el rol
  Autor sobre sus propios posts? Recomendación: no en la primera versión.

## 12. Referencias

- Contexto operativo: tema `harrison-child`,
  `harrison-child/functions.php` (`get_must_viewed_posts`).
- Spec 016 de `apa-headless` — Artículos más visitados en páginas de categoría.
- Spec 015 de `apa-headless` — Páginas de categoría jerárquicas.
- D-13 de Acosatom: CDN, analítica, CMP y redirecciones pendientes.
