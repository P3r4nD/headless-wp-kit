# Validation

## 2026-12-19 — Lectura pública de visitas históricas (0.10.0)

Environment:

- WordPress lab container `hl-wp-demo-wordpress` (WordPress 7.1.5, PHP 8.3)
  with Polylang (`es` and `fr`) and the `harrison-child` theme; plugin source
  replaced in place at `wp-content/plugins/headless-wp-kit` with `podman cp`.
- `post_views` present on the published posts of the lab: ES 482/582 with a
  numeric value, FR 489/586; the rest normalize to `0`.

Tested:

- `php -l` of `headless-wp-kit.php`, `includes/post-views.php`,
  `includes/capabilities.php` and `tests/post-views-smoke.php`.
- `tests/post-views-smoke.php` loaded through `wp-load.php`:
  `POST VIEWS SMOKE OK`, covering route registration, the required `lang`
  enum, normalization of numeric/zero/missing/non-numeric/negative meta, ES
  and FR payloads (types, ascending unique ids, published posts, language,
  positive and zero views), 400 for missing/empty/unknown `lang` and the
  `post_views` block in `capabilities`.
- HTTP requests against `https://wp.lab.localhost:8443`:

| Request | Result |
|---|---|
| `/wp-json/headless/v1/post-views?lang=es` | `200`, `contract: 1`, `lang: "es"`, 582 items (482 with views > 0, 100 with 0), ids ascending, `Cache-Control: public, max-age=60` |
| `/wp-json/headless/v1/post-views?lang=fr` | `200`, `contract: 1`, `lang: "fr"`, 586 items (489/97), ids ascending, same cache header |
| `/wp-json/headless/v1/post-views?lang=xx` | `400 rest_invalid_param` |
| `/wp-json/headless/v1/post-views` | `400 rest_missing_callback_param` |
| `/wp-json/headless/v1/capabilities` | `200`, version `0.10.0`, `post_views: {enabled: true, contract: 1, endpoint: "/headless/v1/post-views"}` |

Reproduce:

```bash
php -l /var/www/html/wp-content/plugins/headless-wp-kit/includes/post-views.php
php /var/www/html/wp-content/plugins/headless-wp-kit/tests/post-views-smoke.php
curl -sk 'https://wp.lab.localhost:8443/wp-json/headless/v1/post-views?lang=es'
```

Not tested:

- A site without Polylang (`lang` is not declared and all published posts are
  returned; verified by code inspection only).
- Non-`post` types, drafts, private or trashed entries with `post_views`
  (excluded by the query and covered by code inspection; the smoke verifies
  every returned id is a published `post`).
- Staging and production uploads; only the lab plugin directory was updated.

## 2026-12-17 — Menú público por ubicación e idioma (0.9.0)

Environment:

- WordPress lab container `hl-wp-demo-wordpress` (WordPress 7.1.5, PHP 8.3)
  with Polylang and the `harrison-child` theme; plugin source mounted at
  `wp-content/plugins/headless-wp-kit`.
- Polylang stores `nav_menus[harrison-child][primary][es] = 3173` and
  `nav_menus[harrison-child][primary][fr] = 1422`.

Tested:

- `php -l` of `includes/menu.php`, `includes/capabilities.php`,
  `tests/menu-smoke.php` and `headless-wp-kit.php`.
- `tests/menu-smoke.php` (WordPress loaded through `wp-load.php`, since the lab
  container has no WP-CLI): `MENU SMOKE OK`, covering route registration,
  argument schema with the language enum, ES/FR resolution, payload contract,
  ordering, 400 for missing/empty/unknown parameters, 404 for an unknown
  location and the `menu` block in `capabilities`.
- HTTP requests against `https://wp.lab.localhost:8443`:

| Request | Result |
|---|---|
| `/wp-json/headless/v1/menu?location=primary&lang=es` | `200`, `contract: 1`, menu `3173` (`Categories - Español`), 83 items, first `Períodos` (object_id 2330, parent 0) |
| `?location=primary&lang=fr` | `200`, menu `1422` (`Categories`), 82 items |
| `?location=primary&lang=xx` | `400 rest_invalid_param` |
| `?location=primary&lang=` | `400 rest_invalid_param` |
| `?location=&lang=es` | `400 rest_invalid_param` |
| `?lang=es` | `400 rest_missing_callback_param` |
| `?location=nope&lang=es` | `404 hwk_menu_not_found` |

- `Cache-Control: public, max-age=60` on successful responses.

Reproduce:

```bash
php /var/www/html/wp-content/plugins/headless-wp-kit/tests/menu-smoke.php
curl -sk --resolve wp.lab.localhost:8443:127.0.0.1 \
  'https://wp.lab.localhost:8443/wp-json/headless/v1/menu?location=primary&lang=es'
```

Not tested:

- Staging and production uploads; the lab plugin directory was updated in place.
- A site without Polylang (the `get_nav_menu_locations()` fallback is covered
  by code inspection, not by a smoke).
- A menu item pointing to a draft post (the filter is implemented but the lab
  menu has no such item).

## 2026-12-14 — Idioma en la API REST (0.8.0)

Environment:

- The same disposable WordPress in Podman as the 0.7.1 entry: WordPress 7.1.5,
  PHP 8.3, `WP_ENVIRONMENT_TYPE=local`, pretty permalinks.
- Polylang 3.9.3 installed for this validation, with `fr` and `es`, default `fr`.
  Two posts, one per language, plus the stock `Hello world!` without a language.

Problem reproduced before the change:

```text
GET /wp-json/wp/v2/posts            -> 20, 19, 1
GET /wp-json/wp/v2/posts?lang=fr    -> 20, 19, 1
GET /wp-json/wp/v2/posts?lang=es    -> 20, 19, 1
```

A plain `WP_Query` with `lang` does filter (`fr` → 19, `es` → 20), so Polylang
was fine and the gap was in the REST collections.

Tested:

- `php -l` of `includes/language.php`, `includes/capabilities.php`,
  `headless-wp-kit.php` and `tests/language-smoke.php`.
- `wp eval-file tests/language-smoke.php`: `LANGUAGE SMOKE OK`, covering the
  declaration with enum, pages, filtering per language, the excluded content
  without language, `400` for an unknown and for an empty value, and the
  `language_filter` block.
- HTTP, with `wp_remote_get` against the disposable site:

| Request | Result |
|---|---|
| `/wp/v2/posts` | `200`, three posts |
| `?lang=fr` | `200`, only the French post |
| `?lang=es` | `200`, only the Spanish post |
| `?lang=xx` | `400 rest_invalid_param` |
| `?lang=` | `400 rest_invalid_param` |

- The previous suites still pass: `ACCESS SMOKE OK`, `LOGIN SMOKE OK`,
  `IMPORT SMOKE OK` and `REST SMOKE OK`.
- The smoke caught one wrong assumption: a post created without a language
  inherits the default one, so the "content without a language" case has to
  remove the term, as legacy content imported before Polylang does.

Reproduce:

```bash
wp plugin install polylang --activate
wp eval-file tests/language-smoke.php
```

Staging (2026-12-14): the 0.8.0 ZIP was uploaded to `staging.cms.aparences.net`
(Polylang with `fr` and `es`). `npm run test:staging` reported `STAGING OK`,
including the new assertions:

| Check | Result |
|---|---|
| `capabilities` version | `0.8.0` |
| `language_filter.enabled` | `true` |
| `/` of the front | only the French fixture |
| `/es/` of the front | only the Spanish fixture |
| A French slug under `/es/actualidad/` | `404` |
| The stock `Hello world!` without a language | absent from both homes |
| Access control and login hardening | unchanged, still green |


## 2026-12-13 — Endurecimiento del login (0.7.1)

Environment:

- The same disposable WordPress in Podman as the 0.7.0 entry: WordPress 7.1.5,
  PHP 8.3, `WP_ENVIRONMENT_TYPE=local`, pretty permalinks.
- Plugin source mounted at `wp-content/plugins/headless-wp-kit`.

Tested:

- `php -l` of `includes/login-guard.php`, `includes/settings.php`, the three
  profiles, `tests/login-smoke.php`, `headless-wp-kit.php` and `uninstall.php`.
- `wp eval-file tests/login-smoke.php`: feature and setting switches, generic
  messages, empty fields preserved, five failures locking the IP and the
  username, a correct password rejected during the lockout, application
  password exclusion, cleanup on success and the enumeration predicates.
  Result: `LOGIN SMOKE OK`.
- The previous suites still pass: `ACCESS SMOKE OK` and `IMPORT SMOKE OK`.
- HTTP flow with the hardening on and `access_mode=open`:

| Check | Result |
|---|---|
| Five failed logins for an unknown user | `200` with the generic message |
| Text `unknown username` / `not registered` in the response | absent |
| Correct password after the lockout | `200` with `Too many login attempts. Try again in 15 minutes.` |
| Application password during the lockout | `200` on `/wp-json/wp/v2/users/me` |
| `/?author=1` | `404` |
| `/wp-signup.php` | `404` |

- The smoke caught two bugs before commit: the cleanup function referenced an
  unset `$user`, and the lockout returned a successful `WP_User` when the
  password was correct. The guard now checks the lock before trusting the
  credential result.
- `authenticate` runs at priority 30, not 5: the credential callbacks at
  priority 20 overwrite an earlier `WP_Error`.

Reproduce:

```bash
wp eval-file tests/login-smoke.php
```

Not tested:

- Staging over HTTPS; that is part of T6.
- A reverse proxy without `mod_remoteip`; the panel shows the loopback warning
  but the shared-counter behaviour was not exercised.
- The exact expiry boundary of the window and the lockout.
- `users_can_register` enabled; only the panel warning is implemented.
- Multisite.

## 2026-12-13 — Control de acceso al CMS (0.7.0)

Environment:

- Disposable WordPress in Podman: `mariadb:11.4` and
  `wordpress:php8.3-apache`, WordPress 7.1.5, PHP 8.3.
- Plugin source mounted at `wp-content/plugins/headless-wp-kit`; no ZIP install.
- Pretty permalinks (`/%postname%/`) so `/wp-json/` reaches the REST API.
- `WP_ENVIRONMENT_TYPE=local` in the disposable site. Application passwords are
  only available over HTTPS or in a non-production environment, so the local
  HTTP container needs this constant; production and staging use HTTPS.

Tested:

- `php -l` of `includes/access.php`, `includes/settings.php`,
  `includes/capabilities.php`, the three profiles, `tests/access-smoke.php` and
  `headless-wp-kit.php`.
- `wp eval-file tests/access-smoke.php`: mode fallback, REST guard with and
  without a user, a previous error preserved, the web 404 predicate, XML-RPC
  and the `access` block in `/capabilities`. Result: `ACCESS SMOKE OK`.
- The smoke caught a real bug: `rest_cookie_check_errors` returns `true` both
  with a valid nonce and when there is no nonce at all, after clearing the
  session. The guard now treats only `is_user_logged_in()` as authenticated.
- HTTP matrix with `Host: localhost`, anonymous requests and a valid
  application password:

| Mode | `/wp-json/` | `/wp/v2/posts` | `?rest_route=` | `/` | `/wp-login.php` | `/robots.txt` | app password | XML-RPC |
|---|---|---|---|---|---|---|---|---|
| `open` | 200 | 200 | 200 | 200 | 200 | 200 | 200 | 200 |
| `rest` | 401 | 401 | 401 | 200 | 200 | 200 | 200 | 404 |
| `rest_and_web` | 401 | 401 | 401 | 404 | 200 | 200 | 200 | 404 |

- The REST filter covers both `/wp-json/...` and `?rest_route=...`.
- An application password reaches `/wp/v2/users/me` with 200 in the three modes.
- Authentication and authorization stay separate: in `rest` mode a Subscriber
  gets 200 on `GET /wp/v2/posts`, 403 on `POST /wp/v2/posts` and 403 on
  `GET /wp/v2/settings`, while an anonymous request gets 401 on all three.
- In WordPress 7.1 `GET /wp/v2/users` is public in the `view` context and
  returns authors, so a 200 there is expected and not a guard bypass.

Reproduce:

```bash
wp eval-file tests/access-smoke.php
```

HTTP matrix (inside the container, with pretty permalinks):

```bash
curl -s -H "Host: localhost" -o /dev/null -w '%{http_code}\n' http://127.0.0.1/wp-json/
curl -s -H "Host: localhost" -u "admin:APP_PASSWORD" \
  -o /dev/null -w '%{http_code}\n' http://127.0.0.1/wp-json/wp/v2/users/me
```

Not tested:

- Staging over HTTPS and the real nginx edge; that is task T7.
- The block editor with the guard active in a browser session.
- Cookie sessions with a valid REST nonce; the smoke and the matrix use
  application passwords and anonymous requests.
- Multisite.

## 2026-12-12 — Importación editorial (0.6.0)

Environment:

- WordPress lab (local container), PHP 8.3.
- Plugin source copied to `wp-content/plugins/headless-wp-kit`; no ZIP install.
- No WP-CLI in the container: the smoke ran with a small bootstrap that loads
  `wp-load.php`.

Tested:

- `php -l` of `includes/import.php` and `tests/import-smoke.php`.
- Existing smoke from 0.5.0: dry-run, create, upsert, unknown field, duplicate,
  missing update, post meta and capability.
- Editorial create with `content`, `excerpt`, two existing categories,
  `museum_id` and draft status.
- Update without editorial keys: the title changes and content, excerpt and
  categories stay.
- Update with content and categories: both replace; the excerpt stays.
- Sanitization without `unfiltered_html`: a `<script>` block is removed.
- Invalid category ID and a `post_tag` ID: 422 and no write.
- Categories without `lang` on the Polylang lab site: 422, a clear error and no
  write; the editorial requests declare `lang`.
- Dry-run: `would_create`, content length and categories in the report, and no
  write.
- Editorial fields on the custom museum type: 422 and no write.
- Batch with one invalid item: 422 and the valid item is not written.
- The schema is restored and the temporary posts and terms are removed.
- Result: `IMPORT SMOKE OK`.

Reproduce:

```bash
wp eval-file tests/import-smoke.php
```

Without WP-CLI, with WordPress loaded:

```bash
cat > /tmp/run-import-smoke.php <<'PHP'
<?php
require '/var/www/html/wp-load.php';
require '/var/www/html/wp-content/plugins/headless-wp-kit/tests/import-smoke.php';
PHP
php /tmp/run-import-smoke.php
```

Not tested:

- The browser import modal and the editor panel.
- Imports above the 500-item, 5 MB or 200k-character limits.
- A real editor user without `unfiltered_html`; the smoke forces the capability
  off for one request.

## 2026-11-24 — WordPress Playground smoke test

Environment:

- WordPress Playground CLI.
- PHP 8.3.
- WordPress `latest` at the time of the test.
- Plugin mounted from the repository; no ZIP install.

Tested:

- Activation and `GET /wp-json/headless/v1/capabilities`.
- `core` profile: preview, redirects, audit and CMS noindex.
- `example` profile: authors, sections, topics, formats, meta and agent blocks.
- Meta registration and REST updates for `hwk_direction`, `hwk_review`,
  `hwk_execution`, `hwk_audience`, `hwk_agents`, `hwk_level`,
  `hwk_requirements`.
- Signature guard: publishing a guide without `hwk_level` returned `403`;
  adding the level and publishing returned `200`.
- Preview token, preview payload, author resolution, terms, and autosave:
  a new autosave was returned with `autosave: true`.
- Redirect and retired manifests.
- `robots.txt` with `Disallow: /` and `X-Robots-Tag: noindex, nofollow`.

Not tested:

- Real hosting, Plesk, PHP-FPM or the application password bridge.
- The block editor UI and the Gutenberg preview button.
- WP-CLI installation, multisite, or a real remote WordPress.
- PHP 8.1 and 8.2 runtime; CI only lints those versions.

Reproduce:

```bash
npx @wp-playground/cli@latest start \
  --path=. \
  --skip-browser \
  --port=9400
```

Playground's auto-login may redirect the first request. Use a cookie jar and
follow redirects when testing REST endpoints.

## 2026-12-10 — Content type manager (0.3.0)

Environment:

- WordPress lab (local container), PHP 8.3.
- Plugin 0.3.0 installed from the ZIP.
- Profile `content-types`.

Tested:

- `php -l` of the plugin, `includes/` and `profiles/`.
- `npm ci && npm run build`; the ZIP includes `assets/build` and excludes `src/` and `node_modules/`.
- Schema save and registration: `hwk_museum` registered, `city` and `museum_id` meta registered, `/capabilities` reports `content_types`.
- REST: `GET/POST /headless/v1/content-types`, `GET /content-types/stats`, `GET /options` (search, exact, id, language), `POST /entities` (es/fr translation), slug-change guard.
- Admin tab: **Settings → Headless WP Kit → Tipos de contenido**, React app, script and style enqueued.
- Editor: `hwk-content-types-editor` enqueued with the schema and language; field condition `exposiciones, expositions`.
- WP-CLI: export/import schema; rename type and field with backup; rename back.
- Import: dry-run without writes, create, upsert by slug, meta update, `type=post`, unknown field, duplicate create, missing update, capability and schema still valid.

Reproduce:

```bash
# PHP lint and build
for f in headless-wp-kit.php includes/*.php profiles/*.php; do php -l "$f"; done
npm ci && npm run build

# Smokes inside the WordPress runtime
wp eval-file tests/post-types-smoke.php
wp eval-file tests/post-types-rest-smoke.php
wp eval-file tests/post-types-admin-smoke.php
wp eval-file tests/post-types-editor-smoke.php

# WP-CLI smoke
WP='wp --path=/var/www/html' bash tests/post-types-cli-smoke.sh
```

Not tested:

- The Gutenberg panel and modal in a real browser session (only the enqueue and the localized contract are checked).
- Yoast settings after renaming a post type slug.
- JSON imports larger than the 500-item / 5 MB limit; the happy path and the limits are covered.
