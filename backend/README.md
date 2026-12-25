# Rudranjali Store PHP MVC backend

This application is a separate PHP 8.2+ service for the existing Next.js storefront. It does not use WordPress or Laravel. Data is stored in MySQL through PDO prepared statements. The public API is versioned under `/api/v1`; the server-rendered store admin is available at `/admin`.

## Requirements

- PHP 8.2 or newer with `pdo_mysql`, `mbstring`, `fileinfo`, `openssl`, and sessions enabled
- MySQL 8.0+
- HTTPS in production
- Apache with `mod_rewrite` or an equivalent rewrite to `public/index.php`

## Local setup: Next.js + PHP MVC in separate folders

Keep the Next.js storefront and PHP API separate. In this repository, the Next.js app is at the repository root and the standalone PHP MVC app is in `backend/`. The PHP backend is not Laravel; use it directly with Laragon's PHP and MySQL.

### 1. Create the database in Laragon

Start MySQL in Laragon, open phpMyAdmin, and import `backend/database/rudranjali_store.sql`. The file creates the `rudranjali_store` database, all tables, and starter Puja catalog data. Alternatively, create an empty database and run the numbered migrations with `php backend/bin/migrate.php` from the repository root; do one setup method, not both.

### 2. Put only the PHP folder under Laragon

Copy this repository's `backend/` folder to a location such as `C:\laragon\www\rudranjali-api`. Keep the Next.js app in a separate folder (for example, `C:\projects\rudranjali-storefront`). Copy `backend/.env.example` to `backend/.env` and set the database credentials to match your Laragon MySQL setup. For local HTTP development use:

```dotenv
APP_ENV=local
APP_DEBUG=true
APP_URL=http://127.0.0.1:8080
FRONTEND_ORIGINS=http://localhost:3000,http://127.0.0.1:3000
DB_HOST=127.0.0.1
DB_PORT=3306
DB_NAME=rudranjali_store
DB_USER=your_laragon_mysql_user
DB_PASSWORD=your_laragon_mysql_password
SESSION_SECURE=false
```

`SESSION_SECURE=false` is only for local HTTP. Use HTTPS and `SESSION_SECURE=true` in production. Never commit `.env` or use a privileged database account in production.

### 3. Start the PHP API

From Laragon Terminal, run the PHP built-in server (adjust the path if your Laragon installation differs):

```bash
php -S 127.0.0.1:8080 -t C:/laragon/www/rudranjali-api/public C:/laragon/www/rudranjali-api/public/index.php
```

Confirm the API responds at `http://127.0.0.1:8080/api/v1/health` with `{"status":"ok"}`. Create the first master admin from Laragon Terminal using `php C:/laragon/www/rudranjali-api/bin/create-master-admin.php admin@example.com "Store Owner"`; it prompts for a password of at least 12 characters. No default/demo admin is created.

### 4. Point the separate Next.js app to PHP

In the Next.js folder, create `.env.local` with:

```dotenv
NEXT_PUBLIC_API_BASE_URL=http://127.0.0.1:8080/api/v1
```

Install dependencies and run the Next.js dev server from that folder. Restart it after changing `.env.local`. The public catalog reads from the PHP API; the Puja Fardo booking flow saves to PHP before opening WhatsApp.

The preview workspace used for this change does not include PHP or MySQL, so the API and migrations must be run in Laragon or another PHP/MySQL host before real data can load. Do not point production settings at a local address.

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
- Use HTTPS and keep `SESSION_SECURE=true`. The admin cookie is HTTP-only and SameSite=None for a separately hosted frontend/API origin. Do not expose payment secrets to the browser.
- Use a least-privilege MySQL account, scheduled encrypted backups, and test database restore procedures.
- Product descriptions are returned as escaped text with line breaks, not executable admin HTML.
- UPI/manual payment records require explicit admin verification. PhonePe credentials and webhook verification are not implemented by this initial backend foundation; do not mark payment or fulfill orders from a browser redirect.

## Current implementation boundary

The schema lays the foundation for catalog, categories, media, pages/sections, Puja Fard bookings, orders, addresses, payments, menus, settings, admins, and audit logs. The current admin UI covers sign-in, store overview, and initial product creation. Full edit/delete workflows and the remaining management modules, storefront account/cart/checkout, uploads, and complete page-builder UI are subsequent implementation work; they are not represented as completed here.
