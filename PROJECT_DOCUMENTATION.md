# Rudranjali Store — Local CMS and Storefront

## Architecture

- **Storefront:** existing Next.js App Router application, React, and Tailwind styling.
- **CMS/API:** custom PHP 8.3 MVC-style REST application under `backend/`, using PDO prepared statements and JSON responses.
- **Database:** MySQL-compatible MariaDB; schema migrations are in `backend/migrations/` and tracked by `schema_migrations`.
- **Local services:** `docker-compose.yml` runs MariaDB and PHP/Apache. Next.js runs with the existing pnpm scripts.
- **Admin:** `/admin`; protected by database-backed PHP sessions, roles, CSRF tokens, and server-side permission checks.
- **Media:** public optimized WebP files live in the API media store; payment screenshots are stored outside the web root and require owner/admin access.

## Local setup

1. Install Docker Compose, Node.js, and pnpm on the local development machine.
2. Copy `.env.example` to `.env`. Replace `DB_PASSWORD` with a strong local-only value. Generate a unique `REVALIDATE_SECRET` (at least 32 random characters, e.g. `openssl rand -hex 32`). Keep `.env` private; it is ignored by Git.
3. Start the database and API from the project root:

   ```sh
   docker compose up --build -d
   ```

4. Apply the database migrations and create the first owner account:

   ```sh
   docker compose exec api php /var/www/html/bin/migrate.php
   docker compose exec api php /var/www/html/bin/create-admin.php
   ```

   Set `ADMIN_NAME`, `ADMIN_EMAIL`, and a unique `ADMIN_PASSWORD` of at least 14 characters in `.env` before the bootstrap command. Remove `ADMIN_PASSWORD` from `.env` after the first owner is created. The bootstrap script never changes an existing account.

5. Install frontend packages and start Next.js:

   ```sh
   pnpm install --frozen-lockfile
   pnpm dev
   ```

6. Open the site at `http://127.0.0.1:3000`, the admin at `/admin`, and the API at `http://127.0.0.1:8080/api/v1`.

The Compose API service overrides the container’s DB host and revalidation URL. `NEXT_PUBLIC_CMS_API_URL` is used by client-side admin/checkout requests; `CMS_API_URL` is used for server-rendered catalog, pages, settings, sitemap, and robots data. `PUBLIC_MEDIA_BASE_URL` must point to the PHP API origin so storefront images resolve correctly.

## Initial settings

Migration `003_default_settings_and_puja_payment_fk.sql` inserts only editable store configuration and enables COD by default. UPI starts disabled until the owner enters a valid UPI ID/account name and explicitly enables online payments. No catalog items, customer records, personal contacts, or payment identifiers are seeded. Global settings are editable under Admin → Settings.

## API surface

Public routes under `/api/v1`:

- `GET /public/settings`
- `GET /public/products`, `/public/categories`, `/public/pages`, `/public/posts`, `/public/tags`, `/public/content-blocks`, `/public/redirects`
- `GET /public/puja-items`, `/public/puja-presets`
- `POST /orders`, `POST /puja-requests`, `POST /payments/submit`
- `GET /auth/csrf`, `POST /auth/login`, `GET /auth/me`, `POST /auth/logout`

Authenticated `/admin/*` routes provide overview/reports, content and product CRUD, variants, categories, tags, reusable content blocks, post taxonomy, orders and Puja status changes, customer/payment reports, payment review, COD collection recording, staff accounts, settings, activity logs, and media upload/metadata/replacement/delete. Page sections can be added, edited, duplicated, removed, and reordered in the page editor. Owners can download or restore a matching JSON database backup from Admin → Backup & restore; restore replaces database records, is limited to 10 MB, requires owner access and CSRF validation, and excludes migration history and active session rows.

Order totals, stock, shipping, variant prices, Puja item prices, and payment eligibility are checked by PHP against the database. UPI QR content is generated from the saved order/request amount. UTR and screenshot submissions remain **unpaid** until an owner/admin manually verifies them. COD stays **unpaid** until an owner/admin records actual collection. An uploaded screenshot is never treated as payment verification.

## Caching and SEO

Next.js public CMS reads use tagged revalidation. After authorized content/settings/media mutations, PHP sends an authenticated request to `/api/revalidate` using `NEXT_REVALIDATE_URL` and `REVALIDATE_SECRET`. SEO metadata supports global defaults, page/post/product titles and descriptions, canonical URLs, Open Graph image, noindex, JSON-LD, a dynamic sitemap, and configurable robots policy. The revalidation endpoint accepts only an explicit allowlist of tags and compares the shared secret in constant time.

## Security and data handling

- Never commit `.env`, uploaded media, private payment evidence, database dumps, or credentials.
- Change the sample database/admin credentials before local use; do not reuse local credentials in production.
- Configure `APP_ENV=production`, HTTPS, the exact production `FRONTEND_ORIGIN`, the correct API/media origins, and a newly generated revalidation secret before deployment.
- Admin writes require an active user, role authorization, and a CSRF token. Database queries are parameterized; uploaded files are MIME/dimension checked and re-encoded.
- Public API output excludes internal settings and hides the UPI ID while online payment is disabled.
- This project does not include automated payment-gateway verification. Manual review is required.

## Current implementation limits

The original WordPress data has not been imported; a temporary read-only compatibility adapter is optional and disabled unless `LEGACY_WP_API_URL` is explicitly configured. Existing business data should be imported only from an owner-provided export. Backup/restore is record-level JSON, not a schema migration or a replacement for encrypted off-site backups; it requires matching installed migrations and should be tested against a disposable database before production use.

PHP lint, migrations, API integration tests, database backup/restore, and full commerce verification were not run in this workspace: PHP is not installed and the Docker daemon is unavailable. Run the documented local Compose workflow to complete backend and database validation, then exercise the checkout, payment-review, and Puja-request flows with a disposable database.
