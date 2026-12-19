# Headless WP Kit

A small WordPress plugin for a headless stack. WordPress stays as the editorial
backend; a separate frontend renders the public site.

## What it provides

- Signed preview tokens with autosave support.
- A capabilities endpoint for an external control panel, CLI or agent.
- Optional editorial profiles: authors, sections, topics, formats, signature,
  guide fields and agent-aware block styles.
- CMS noindex headers, `robots.txt` rules and sitemap hardening.
- Redirect and retired-path manifests.
- A minimal audit table.
- Application password support behind PHP-FPM and some hosting panels.
- An optional access guard that requires WordPress authentication for the REST
  API and the public site, without HTTP Basic Auth or IP allowlists.
- Optional login hardening: generic errors, attempt limits by IP and username,
  closed signup screens and no author enumeration.
- Language filtering for REST collections when Polylang is active.
- A public read-only menu endpoint resolved by location and language.
- A public read-only post views endpoint with the historical `post_views`
  value of each published post, filtered by language.

It does not include a frontend. The frontend can be Astro, Next, a static site or
any application that consumes the WordPress REST API.

## Requirements

- Self-hosted WordPress 6.5+.
- PHP 8.1+.
- A frontend base URL for preview links.

WordPress.com is not supported: the plugin needs plugin installation and a
self-hosted WordPress.

## Installation

1. Copy this directory to `wp-content/plugins/headless-wp-kit` or install the ZIP.
2. Activate the plugin.
3. Open **Settings → Headless WP Kit**.
4. Set the **Frontend URL**.
5. Choose a profile:
   - `core`: preview, redirects, audit, CMS noindex.
   - `example`: the same plus the editorial model and agent block styles.
6. If you use `example`, create the example terms from the settings screen.
7. Create a read-only user and an application password for the frontend.

## Profiles

The active profile controls the features and content model.

### Core

- Preview tokens.
- Redirects and retired paths.
- Audit.
- CMS noindex.
- Access control for the REST API and, optionally, the public site.

### Example editorial site

- Everything in core.
- `hwk_author` post type.
- `hwk_section`, `hwk_topic` and `hwk_format` taxonomies.
- `hwk_direction`, `hwk_review`, `hwk_execution`, `hwk_audience`,
  `hwk_agents`, `hwk_level` and `hwk_requirements` meta.
- Signature guard for publishing.
- Agent block styles for `core/group`: `hwk-agent-public`,
  `hwk-agent-labeled`, `hwk-agent-restricted`.

The example profile is a starting point. Site-specific profiles can be added
under `profiles/` and selected with the `profile` setting.

## REST endpoints

| Endpoint | Auth | Purpose |
|---|---|---|
| `GET /wp-json/headless/v1/capabilities` | Public | Kit version, profile, features and content model. |
| `GET /wp-json/headless/v1/preview-token/<id>` | Editor | Mint a preview token. |
| `GET /wp-json/headless/v1/preview/<id>?token=...` | Read | Preview payload, including the editor's autosave. |
| `GET /wp-json/headless/v1/redirects` | Public | Redirect manifest. |
| `GET /wp-json/headless/v1/retired` | Public | Retired paths manifest. |
| `GET /wp-json/headless/v1/menu?location=primary&lang=es` | Public | Classic menu entries for a location and language, in order. |
| `GET /wp-json/headless/v1/post-views?lang=es` | Public | Historical `post_views` per published post, ordered by id. |

Preview tokens are HMAC-signed with `wp_salt('auth')` and expire after the
configured TTL. They are not stored in the database.

## Languages

Polylang filters `WP_Query` by language but not the REST collections, so a
request for one language returns every language in the site. With Polylang
active, the kit adds a `lang` parameter to the core collections:

```text
GET /wp-json/wp/v2/posts?lang=fr
```

- A configured language returns only content in that language.
- An unknown or empty value returns `400 rest_invalid_param`.
- Without `lang` the collection is not filtered: the response is the same as
  plain WordPress.
- Content without a language does not appear in filtered collections.
- It covers posts, pages and any public post type exposed in REST.
- Without Polylang the parameter is not declared and nothing changes.

`capabilities` reports it under `language_filter`.

## Menus

WordPress keeps `wp/v2/menus` and `wp/v2/menu-items` behind
`edit_theme_options`. The kit exposes a public read-only endpoint instead:

```text
GET /wp-json/headless/v1/menu?location=primary&lang=es
```

- `location` is required; `lang` is required when Polylang is active and its
  enum contains the configured languages.
- With Polylang, the menu is resolved from the plugin's `nav_menus` option for
  the active theme, location and language. Without Polylang, the theme location
  is used and `lang` is not declared.
- The response carries `contract: 1`, `location`, `lang`, `menu` (`id`, `name`,
  `slug`) and `items` ordered by `order` and `id`.
- Each item has `id`, `order`, `parent` (parent menu item ID, `0` at the root),
  `type`, `object`, `object_id`, `title` and `url`.
- Menu items linked to unpublished posts or missing terms are omitted.
- A missing menu returns `404 hwk_menu_not_found`; invalid parameters return
  `400 rest_invalid_param`.
- `capabilities` reports it under `menu` with the contract version.

## Post views

The kit exposes the historical `post_views` post meta in a public read-only
endpoint so a frontend build can rank published posts without credentials:

```text
GET /wp-json/headless/v1/post-views?lang=es
```

- With Polylang, `lang` is required and its enum contains the configured
  languages; only published `post` entries in that language are returned.
  Without Polylang, `lang` is not declared and all published posts are returned.
- The response carries `contract: 1`, `lang` and `items` ordered by `id`
  ascending. Each item has `id` (positive integer) and `views` (integer `>= 0`).
- A missing, non-numeric or negative `post_views` value is returned as `0`.
- Successful responses send `Cache-Control: public, max-age=60`.
- It is read-only: it does not increment counters, create tables or expose
  titles, URLs or other editorial fields.
- `capabilities` reports it under `post_views` with the contract version.

## Access control

The `access_control` feature has three modes, set in **Settings → Headless WP
Kit → CMS access**:

| Mode | Anonymous REST API | Anonymous public site |
|---|---|---|
| `open` | 200 | 200 |
| `rest` | 401 | 200 |
| `rest_and_web` | 401 | 404 |

The guard only authenticates. Permissions still come from WordPress: a
logged-in subscriber passes the guard and receives 403 where the route requires
more.

- People sign in at `wp-login.php` with their WordPress account.
- Machines use an application password. No HTTP Basic Auth and no IP allowlist
  is needed, so a changing IP does not break access.
- The REST filter covers both `/wp-json/...` and `?rest_route=...`.
- `/xmlrpc.php` answers 404 in the protected modes.
- `wp-login.php`, `wp-admin`, `wp-cron.php` and `robots.txt` stay reachable.

When the guard is active, routes documented as public (`capabilities`,
`content-types`, `redirects`, `retired`, `menu`, `post-views`) require
authentication too.

## Login hardening

The `login_hardening` feature is off by default. When it is on:

- An unknown username and a wrong password return the same message.
- Failures are counted by client IP and by username, with a configurable
  window, threshold and lockout.
- A correct password is rejected while the lockout is active.
- A successful login clears both counters and locks.
- Application passwords and cookie sessions are never counted or locked.
- `?author=N`, `wp-signup.php` and `wp-registration.php` answer 404.

The panel shows the client IP read from `REMOTE_ADDR` and warns when it is a
loopback address or when registration is open. It never changes
`users_can_register`.

## Preview flow

1. The editor clicks Preview or opens the meta box preview button.
2. WordPress signs a short-lived token and redirects to
   `<frontend>/preview/<id>/?token=...`.
3. The frontend calls `/headless/v1/preview/<id>?token=...` with a read-only
   application password.
4. The plugin returns the current post plus the editor's autosave.

The WordPress session does not travel to the frontend.

## Editorial model

The example profile uses namespaced keys to avoid collisions:

- Post type: `hwk_author`.
- Taxonomies: `hwk_section`, `hwk_topic`, `hwk_format`.
- Meta: `hwk_direction`, `hwk_review`, `hwk_execution`, `hwk_audience`,
  `hwk_agents`, `hwk_level`, `hwk_requirements`.

The signature guard blocks publishing a post without direction, review and
execution. Guides also require a level.

## Security notes

- The CMS is expected to be `noindex`; the frontend is the public site.
- The plugin does not set `blog_public`; keep it at `1` so Yoast does not mark
  content as `noindex`. The kit handles CMS noindex through headers and
  `robots.txt`.
- Do not reuse production credentials in a lab or a preview.
- Do not expose the CMS admin or REST to the public beyond what the frontend
  needs. Set **CMS access** to `rest` or `rest_and_web` when the CMS is not
  meant to be read anonymously.
- Review the generated settings and terms before publishing.

## Development

```bash
bash bin/build.sh
```

This creates `dist/headless-wp-kit.zip` with the plugin files.

## Status

Smoke-tested in WordPress Playground on 2026-11-24 (PHP 8.3, latest WordPress):
activation, capabilities, example profile, meta, signature guard, preview and
autosave, redirects, retired paths, robots and noindex headers.

Not yet tested on real hosting, Plesk, PHP-FPM, the block editor UI or a real
remote WordPress. See `VALIDATION.md`.

## License

GPL-2.0-or-later. See `LICENSE`.
