# Validation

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
