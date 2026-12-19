=== Headless WP Kit ===
Contributors: headlesswpkit
Tags: headless, rest-api, preview, decoupled, editorial
Requires at least: 6.5
Requires PHP: 8.1
Stable tag: 0.10.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A small headless WordPress kit: signed previews, editorial profiles, REST capabilities and CMS hardening.

== Description ==

Headless WP Kit keeps WordPress as the editorial backend and lets a separate frontend render the public site.

It provides:

* Signed preview tokens for drafts and published posts, including the editor's autosave.
* A capabilities endpoint for an external control panel or CLI.
* An optional editorial profile with authors, sections, topics, formats, signature fields and agent-aware blocks.
* CMS noindex headers, robots.txt rules and sitemap hardening.
* Redirect and retired-path manifests.
* A minimal audit log.
* Application password support behind PHP-FPM and some hosting panels.
* An optional access guard that requires WordPress authentication for the REST API and the public site, without HTTP Basic Auth or IP lists.
* Optional login hardening: generic errors, attempt limits by IP and username, closed signup screens and no author enumeration.
* Language filtering for REST collections when Polylang is active: `?lang=fr` returns only French content and an unknown language is a 400.
* A public read-only menu endpoint resolved by location and language: `/wp-json/headless/v1/menu?location=primary&lang=es`.
* A public read-only post views endpoint with historical `post_views` per published post: `/wp-json/headless/v1/post-views?lang=es`.

The plugin does not include a frontend. You can use Astro, Next, a static site or any application that consumes the WordPress REST API.

This plugin is for self-hosted WordPress. It is not a WordPress.com plugin.

== Installation ==

1. Upload the plugin ZIP and activate it.
2. Go to Settings → Headless WP Kit.
3. Set the Frontend URL, for example `https://example.com`.
4. Choose the `core` or `example` profile.
5. If you use the example profile, create its example terms from the settings screen.
6. Create a read-only WordPress user and an application password for the frontend.
7. Optionally set **CMS access** to require authentication for the REST API and the public site.
8. Point the frontend at the REST API and the preview route.

The frontend must implement `/preview/<id>/` and consume the preview data from `/wp-json/headless/v1/preview/<id>?token=...`.

== Frequently Asked Questions ==

= Does this replace WordPress themes? =

No. WordPress stops rendering the public site. A separate frontend renders it.

= Does it work with WordPress.com? =

No. It targets self-hosted WordPress installations where plugins can be installed.

= Does it require the editorial profile? =

No. The `core` profile provides preview, redirects, audit and CMS hardening. The `example` profile adds the editorial model.

= How do I create a custom post type? =

Go to **Settings → Headless WP Kit → Tipos de contenido**. Create the type,
add fields and relationships, and use **Importar** to load a schema JSON. The
type is registered from the saved schema, not from plugin code.

= Where is the frontend URL configured? =

In Settings → Headless WP Kit. You can also filter it with `hwk_frontend_url`.

= How do I close the CMS to anonymous readers? =

Go to Settings → Headless WP Kit and set **CMS access** to **REST API** or
**REST API and public site**. People sign in with their WordPress account and the
frontend uses an application password. No HTTP Basic Auth or IP allowlist is
needed, so a changing IP does not break access.

With the guard active, routes that are otherwise public also require
authentication: `capabilities`, `content-types`, `redirects`, `retired`, `menu` and
`post-views`.

= Does the login limit affect the frontend? =

No. Application passwords and cookie sessions do not go through the login
form, so they are never counted or locked. The limit only applies to
`wp-login.php`.

= Are credentials stored by the plugin? =

No. Application passwords and other secrets belong to the users and the hosting environment. The plugin stores only settings and audit rows.

= Does the REST API filter by language? =

Only when Polylang is active. Core collections such as `/wp/v2/posts` and
`/wp/v2/pages` then accept `?lang=fr` and return a single language. WordPress
does not do this on its own: Polylang filters `WP_Query` but not REST
collections, so without the kit a request for one language returns every
language in the site.

An unknown or empty value returns `400 rest_invalid_param`, so a misconfigured
frontend fails loudly instead of showing content in the wrong language. Without
`lang` the collection is not filtered, and without Polylang the parameter is not
declared at all.

== Changelog ==

= 0.10.0 =
* Endpoint público de solo lectura `GET /wp-json/headless/v1/post-views?lang=es` con las visitas históricas `post_views` de los posts publicados (spec 009).
* Con Polylang, `lang` es obligatorio con el enum de idiomas y filtra los posts; sin Polylang no se declara y devuelve todos los publicados.
* Respuesta `contract: 1`, `lang` e `items` (`id`, `views`) ordenados por `id`; valores ausentes, no numéricos o negativos se normalizan a `0`.
* `Cache-Control: public, max-age=60`; solo lectura, sin contador ni escrituras. `capabilities` anuncia `post_views`.

= 0.9.0 =
* Endpoint público de solo lectura `GET /wp-json/headless/v1/menu?location=primary&lang=es` que resuelve el menú clásico por ubicación e idioma (spec 007).
* Respuesta `contract: 1`, `location`, `lang`, `menu` e `items` ordenados; entradas ligadas a contenidos no publicados se omiten.
* `404 hwk_menu_not_found` y `400 rest_invalid_param` en parámetros inválidos. `capabilities` anuncia `menu`.

= 0.8.0 =
* Idioma en la API REST (spec 006): las colecciones aceptan `lang` y devuelven un solo idioma cuando Polylang está activo.
* Un idioma desconocido o vacío devuelve `400 rest_invalid_param` en vez de una lista con todos los idiomas.
* El filtro cubre entradas, páginas y cualquier tipo de contenido público en REST.
* `capabilities` informa del filtro en `language_filter`. Sin Polylang no se declara el parámetro y nada cambia.

= 0.7.1 =
* Endurecimiento del login (spec 005): mensajes genéricos, límite de intentos por IP y por usuario, bloqueo temporal, pantallas de inscripción cerradas y `?author=N` con 404.
* Las application passwords y las sesiones por cookie no cuentan como intentos ni se bloquean.
* Ajustes de umbrales, ventana y bloqueo, con aviso si la IP detectada es loopback o si el registro está abierto.

= 0.7.0 =
* Control de acceso: modo `open`, `rest` o `rest_and_web` que exige autenticación de WordPress en la API REST y, opcionalmente, en la web pública.
* 401 en `/wp-json` y en `?rest_route=` sin credenciales; 404 en la web pública no autenticada.
* `/xmlrpc.php` cerrado en los modos protegidos.
* Sin Basic Auth, sin listas de IP y sin dependencia de la red del cliente.
* `/capabilities` informa del modo activo en `access`.

= 0.6.0 =
* Importación editorial: `content`, `excerpt` y `categories` por ID de término existente en `post` y `page`.
* Saneado con `wp_kses_post` salvo `unfiltered_html`, validación todo-o-nada e informe con longitudes y categorías aplicadas.
* En sitios Polylang, `categories` exige `lang` para no asignar términos de otro idioma.
* Presente sustituye; ausente no modifica. Contrato retrocompatible con 0.5.0.

= 0.5.0 =
* Resuelve el nombre y la ciudad del museo según el idioma de la exposición, con alias y ciudad por idioma (`es`, `fr`, `en`) y caída al valor original.

= 0.4.0 =
* Campo REST `museum` para el bloque de exposiciones.

= 0.3.0 =
* Content type manager: post types, fields and relationships defined from the admin UI.
* REST endpoints for the schema, entity options, entity creation and stats.
* Gutenberg fields panel, relationship selector and create-entity modal.
* WP-CLI commands to export/import the schema and rename type slugs or field keys with a backup.
* Validated JSON content import with dry-run, upsert, language and per-item report.
* Admin and editor UI built with `@wordpress/scripts`.

= 0.1.0 =
* Initial release: preview tokens, capabilities, core and example profiles, editorial meta, agent block styles, SEO hardening, redirects and audit.
