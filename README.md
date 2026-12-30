# EB Technologies website

Static marketing pages served through PHP, plus a PHP admin backed by a small database layer for editable content, settings and blog posts. Hosted on Hostinger; pushing to `master` deploys to the preview site root.

## Structure

- `inc/templates/*.html` - page markup served by the matching `index.php` through `inc/pages.php`.
- `inc/pages.php` - DOM text/link overrides for each page and shared chrome (header, footer, cookie notice).
- `inc/db.php` - PDO connection and automatic table creation/seeding.
- `inc/posts.php` - blog posts, archive pagination, single post renderer.
- `inc/settings.php` - blog page copy and closing CTA settings.
- `inc/layout.php` - shared header/footer layout for the PHP blog pages.
- `jaunumi/index.php`, `jaunumi/post.php` - blog archive and post renderer, reached through `/jaunumi/<slug>/` (see `.htaccess`).
- `admin/` - content admin at `/admin/`.
- `private/` (outside the webroot, not in git) - `config.php`, optional legacy `data/*.json`, and `admin.json` (password hash).

## Database

Content, settings and posts live in three tables: `<prefix>content`, `<prefix>settings` and `<prefix>posts`. By default the site uses SQLite at `private/data/site.sqlite`, so the preview and local development work without setup. For a MySQL database, add a `db` block to `private/config.php`:

```php
'db' => [
    'driver' => 'mysql',
    'host' => 'localhost',
    'name' => 'u976787655_ebtech',
    'user' => 'u976787655_ebtech',
    'pass' => '...',
    'prefix' => 'ebt_',
],
```

The prefix should start with `ebt_` so the site's tables are easy to identify and coexist with old WordPress tables in the same database. Tables are created automatically on first connection; run the setup tool explicitly if preferred:

```
php tools/setup-db.php
php tools/setup-db.php --import-json   # import legacy private/data/*.json
```

The initial blog archive is seeded from `inc/posts-seed/` once, when the `posts` table is first created. Existing posts edited in the admin live in the database from then on.

## Admin

1. Set or reset the password on the server:

   ```
   php tools/set-admin-password.php
   ```

   A random password is written to `private/admin-password.txt` (0600). Pass a value instead to choose one: `php tools/set-admin-password.php 'my-long-password'`.

2. Sign in at `/admin/`.

The page editor exposes the editable text in each page's `<main>`: headings, paragraphs, button labels and link text, grouped by section with plain-language field labels. Link targets and page structure are fixed for the client. The "Kontakti un uzņēmums" page edits company details and contact details (name, tagline, registration number, phone, email, X handle) once, and those values are applied across the header, footer and contact sections of every page, including the blog layout. "Jaunumu lapa" is listed under Lapas alongside the regular pages. Blog posts, blog page copy and password are managed from their own sections. Edits are stored in the database, not in the git checkout, so deploys preserve them.

## Local preview

```
php -S 127.0.0.1:8099 -t .
```

`php -S` ignores `.htaccess`, so `/jaunumi/<slug>/` needs a router that maps the path to `jaunumi/post.php?slug=...` when previewing locally. To test the admin login locally, set a local password with `php tools/set-admin-password.php`; `private/` outside the checkout is shared by local preview.
