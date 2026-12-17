---
estado: implementada
actualizado: 2026-12-17
---

# Spec 007 — Menú público por ubicación e idioma

Estado: implementada (2026-12-17). Validación en staging pendiente.

## 1. Contexto y objetivo

El frontend de Aparences necesita leer en build el orden del menú de categorías
de WordPress (`primary` en español, «Categories - Español»). Ese menú lo mantiene
una persona en **Apariencia → Menús** y cambia sin tocar código; el build solo
debe leerlo.

Los endpoints de menús de WordPress (`wp/v2/menus`, `wp/v2/menu-items`) no son
públicos: en anónimo responden 401 y exigen capacidad `edit_theme_options` o el
filtro `rest_menu_read_access`. `wp/v2/navigation` es público, pero solo devuelve
las navegaciones en bloque que existen en la base (hoy en francés), no el menú
clásico asignado a `primary`.

Con Polylang, el menú asignado a una ubicación depende del idioma: la opción de
Polylang guarda `nav_menus[<tema>][<ubicación>][<idioma>] = <id del menú>`. En el
laboratorio, `primary`/`es` apunta al menú 3173 y `primary`/`fr` al 1422.

El objetivo es exponer un endpoint público de solo lectura que resuelva el menú
clásico por ubicación e idioma y devuelva sus entradas normalizadas para que el
build del frontend pueda ordenar sin credenciales.

## 2. Usuarios

- **Front (consumidor máquina):** pide el menú de una ubicación en un idioma y
  recibe sus entradas en orden.
- **Editor:** reordena el menú en Apariencia → Menús y ve el cambio en el
  siguiente build.
- **QA:** prueba el contrato sin credenciales y detecta cambios de esquema.

## 3. Historias de usuario

- **HU-1.** Como front, quiero obtener en una sola petición pública las entradas
  del menú de una ubicación e idioma, para no usar credenciales en el build.
- **HU-2.** Como editor, quiero que el orden que dejo en Apariencia → Menús sea
  el que recibe el frontend en el siguiente build.
- **HU-3.** Como QA, quiero que el contrato tenga una versión y que un idioma o
  una ubicación inexistente devuelva un error explícito.

## 4. Definiciones

- **Ubicación:** clave de ubicación de menú registrada por el tema, por ejemplo
  `primary`.
- **Menú resuelto:** menú clásico (`nav_menu`) asignado a la ubicación en el
  idioma pedido. Con Polylang se resuelve con su opción `nav_menus`; sin
  Polylang se usa `get_nav_menu_locations()`.
- **Entrada de menú:** `WP_Post` de tipo `nav_menu_item` devuelto por
  `wp_get_nav_menu_items()`.
- **Contrato:** forma y tipos de la respuesta JSON, versionados con `contract`.

## 5. Requisitos funcionales

- **RF-1.** EL SISTEMA expone `GET /wp-json/headless/v1/menu` como ruta pública
  de solo lectura (`permission_callback` abierto), sin credenciales.
- **RF-2.** EL SISTEMA acepta `location` obligatorio y, con Polylang activo,
  `lang` obligatorio con uno de los idiomas configurados. Los valores se
  validan antes del callback: ausente, vacío o fuera del enum producen 400.
- **RF-3.** Sin Polylang, la ruta no declara `lang` y resuelve la ubicación con
  `get_nav_menu_locations()`.
- **RF-4.** Con Polylang, EL SISTEMA resuelve el menú desde la opción `polylang`
  en `nav_menus[get_stylesheet()][location][lang]`.
- **RF-5.** SI no hay menú asignado a la ubicación e idioma, o el menú no existe,
  ENTONCES responde 404 con un `WP_Error` identificable.
- **RF-6.** LA RESPUESTA incluye `contract` (entero, hoy `1`), `location`,
  `lang`, `menu` con `id`, `name` y `slug`, e `items` en una lista ordenada por
  `order` ascendente y, en empate, por `id` ascendente.
- **RF-7.** Cada entrada de `items` incluye `id`, `order`, `parent`, `type`,
  `object`, `object_id`, `title` y `url`. `parent` es el ID de la entrada de
  menú padre o `0` si es de nivel superior; `object_id` es el ID del objeto
  enlazado (por ejemplo, el ID de la categoría).
- **RF-8.** EL SISTEMA omite las entradas de tipo `post_type` cuyo post no esté
  publicado y las de tipo `taxonomy` cuyo término no exista; tampoco devuelve
  campos privados ni el contenido de los objetos enlazados.
- **RF-9.** EL SISTEMA devuelve `Cache-Control: public, max-age=60` en las
  respuestas correctas.
- **RF-10.** EL SISTEMA no escribe en WordPress ni modifica menús o contenido.
- **RF-11.** `GET /wp-json/headless/v1/capabilities` informa del endpoint de
  menú, su contrato y que está activo, sin alterar los bloques existentes.

## 6. Requisitos no funcionales

- **RNF-1.** Compatibilidad: WordPress 6.5+ y PHP 8.1+; sin Polylang el endpoint
  sigue resolviendo la ubicación del tema.
- **RNF-2.** Seguridad: solo lectura, sin secretos ni datos privados; mismo
  tratamiento de acceso que el resto de rutas públicas del kit (si el guard de
  la 004 está activo, requiere autenticación como las demás).
- **RNF-3.** i18n: textos nuevos en inglés con `__()`.
- **RNF-4.** Tests: humo en `tests/menu-smoke.php` con la ruta registrada,
  resolución ES/FR, orden, contrato, 400 y 404.
- **RNF-5.** Sin dependencias nuevas; el endpoint funciona con el perfil activo
  sin requerir un flag de perfil.

## 7. Casos límite

- Ubicación inexistente o sin menú: 404.
- Idioma sin menú en esa ubicación: 404.
- `location` vacío o ausente: 400.
- `lang` vacío, ausente o no configurado con Polylang: 400.
- Menú sin entradas: 200 con `items: []`.
- Entrada de tipo post a un borrador: se omite.
- Entrada de tipo enlace personalizado: se devuelve con `type: custom`,
  `object: custom`, `object_id` y `url` tal cual los guarda WordPress.
- Menú con entradas duplicadas de la misma categoría: se devuelven ambas; el
  consumidor decide (la spec 013 usa la primera aparición de cada bloque).

## 8. Fuera de alcance

- Renderizar el menú en el frontend.
- Devolver el árbol anidado ya montado o los hijos de cada entrada.
- Exponer menús por idioma mediante `wp/v2/menus` o `wp/v2/menu-items`.
- Escribir, crear o reordenar menús por REST.
- Navegaciones en bloque (`wp_navigation`).
- Caché persistente o invalidación al guardar el menú.

## 9. Criterios de finalización

- `GET /wp-json/headless/v1/menu?location=primary&lang=es` responde 200 en
  anónimo con `contract: 1` y las 83 entradas del menú ES en orden.
- La misma petición con `lang=fr` resuelve el menú francés.
- `lang=xx`, `lang=` o `location=` devuelven 400; una ubicación sin menú, 404.
- `capabilities` anuncia el endpoint y su contrato.
- `tests/menu-smoke.php` imprime `MENU SMOKE OK`.
- La suite del kit y los smokes existentes siguen pasando.

## 10. Decisiones

- **D1.** El endpoint vive en el kit y es público de solo lectura: el build no
  lleva credenciales y el menú no es contenido privado.
- **D2.** La resolución del menú por idioma lee la opción de Polylang
  `nav_menus` en lugar de depender de la ubicación cruda del tema, que devuelve
  el menú del idioma por defecto. Alternativa descartada: filtrar menús por el
  idioma del término, que en Polylang no está asignado a los `nav_menu`.
- **D3.** El contrato va versionado con `contract: 1`: un cambio incompatible
  incrementa la versión y el build del frontend puede fallar de forma explícita.
- **D4.** Se devuelve una lista plana con `parent` y `order`: el consumidor
  reconstruye el bloque que necesite sin imponer una forma de árbol.
- **D5.** Se incluye `id` de la entrada de menú, además de `parent`: sin él no
  se pueden relacionar hijos y padres cuando una categoría aparece duplicada.
- **D6.** Sin Polylang no se declara `lang`: el endpoint sigue siendo útil en un
  sitio monolingüe sin romper la petición.
- **D7.** No depende de un flag de perfil: el menú es una capacidad base del
  kit, igual que `capabilities` o los manifiestos de redirecciones.

## 11. Referencias

- Spec 006 — Idioma en la API REST: `hwk_language_available()` y
  `hwk_languages()`.
- `includes/composition.php`: ejemplo de ruta pública con `__return_true`.
- WordPress REST API: `WP_REST_Menus_Controller` y
  `WP_REST_Menu_Items_Controller` (acceso de lectura restringido desde 6.8).
- Polylang: opción `polylang` → `nav_menus`.
- Spec 013 de Aparences — Páginas de categoría jerárquicas: consumidor del
  orden del menú.
