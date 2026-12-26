# Rudranjali Store PHP MVC backend

This application is a separate PHP 8.2+ service for the existing Next.js storefront. It does not use WordPress or Laravel. Data is stored in MySQL through PDO prepared statements. The public API is versioned under `/api/v1`; the server-rendered store admin is available at `/admin`.

## Requirements

- PHP 8.2 or newer with `pdo_mysql`, `mbstring`, `fileinfo`, `openssl`, and sessions enabled
- MySQL 8.0+
- HTTPS in production
- Apache with `mod_rewrite` or an equivalent rewrite to `public/index.php`

## Local setup

1. Create a MySQL database and a restricted database user. Grant that user access only to the store database.
2. Copy `.env.example` to `.env` in this directory and set `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`, `APP_URL`, and the exact `FRONTEND_ORIGINS` allowed to call the API. For local HTTP on Laragon, set `APP_ENV=local`, `APP_URL=http://127.0.0.1:8080`, and `SESSION_SECURE=false`; the session cookie will use `SameSite=Lax` so the browser retains the admin login. Never commit `.env`.
3. From the repository root, apply the numbered SQL migrations: `php backend/bin/migrate.php`.
4. Create the first master administrator interactively: `php backend/bin/create-master-admin.php admin@example.com "Store Owner"`. The password is requested through standard input and must be at least 12 characters. No default/demo credentials are created.
5. Point the PHP host's document root to `backend/public`. For a local development server, run `php -S 127.0.0.1:8080 -t backend/public backend/public/index.php` and open `http://127.0.0.1:8080/admin/login`. With Laragon Apache, `http://localhost/admin/login` works when its document root is `backend/public`; when the project is served from a subfolder, use that subfolder's `/admin/login` URL. The admin redirects and form links now preserve the detected app base path instead of forcing `/rudranjali-api/public`.
6. Set `NEXT_PUBLIC_API_BASE_URL` in the Next.js/Vercel project to the API origin plus path, for example `https://api.example.com/api/v1`, then redeploy the frontend.

The preview workspace used for this change does not include PHP or MySQL, so the PHP service and migrations must be run in a PHP/MySQL host before real data can load. Do not point production settings at a local address.

## API routes currently implemented

- `GET /api/v1/health`
- `GET /api/v1/homepage`
- `GET /api/v1/products` (`search`, `category`, `material`, `bestseller`, `new`, `combo`, `featured`, `page`, `perPage`)
- `GET /api/v1/products/{slug}`
- `GET /api/v1/categories`
- `GET /api/v1/categories/{slug}`
- `GET /api/v1/puja-items` (`search`, `category`)
- `GET /api/v1/puja-presets`
- `GET /api/v1/products/{slug}/variants`
- `GET /api/v1/pages/{slug}`
- `GET /api/v1/menus?location=header`
- `GET /api/v1/settings/public`
- `POST /api/v1/bookings` (persists the fard and returns a pending booking; it does not claim WhatsApp delivery)
- Admin session endpoints: `POST /api/v1/admin/login`, `GET /api/v1/admin/me`, `GET|POST /api/v1/admin/products`

Public list APIs expose only active/published records. Admin mutations require an authenticated session and CSRF token. Admin roles are master, content, and SEO; product editing is limited to master/content roles. A master admin is created only through the CLI utility.

## Deployment and security

- Keep the PHP API on a PHP-capable host or API subdomain; Vercel's Next.js deployment does not execute this PHP application.
- Configure the exact storefront origin in `FRONTEND_ORIGINS`; do not use `*` with credentialed admin sessions.
- Use HTTPS and keep `SESSION_SECURE=true` in production. The admin cookie is HTTP-only and uses SameSite=None for a separately hosted frontend/API origin; local HTTP uses SameSite=Lax. Do not expose payment secrets to the browser.
- Use a least-privilege MySQL account, scheduled encrypted backups, and test database restore procedures.
- Product descriptions are returned as escaped text with line breaks, not executable admin HTML.
- UPI/manual payment records require explicit admin verification. PhonePe credentials and webhook verification are not implemented by this initial backend foundation; do not mark payment or fulfill orders from a browser redirect.

## Current implementation boundary

The schema lays the foundation for catalog, categories, media, pages/sections, Puja Fard bookings, orders, addresses, payments, menus, settings, admins, and audit logs. The current admin UI covers sign-in, store overview, and initial product creation. Full edit/delete workflows and the remaining management modules, storefront account/cart/checkout, uploads, and complete page-builder UI are subsequent implementation work; they are not represented as completed here.
