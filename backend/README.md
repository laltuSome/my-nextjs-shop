# Rudranjali Store PHP MVC backend

This application is a separate PHP 8.2+ service for the existing Next.js storefront. It does not use WordPress or Laravel. Data is stored in MySQL through PDO prepared statements. The public API is versioned under `/api/v1`; the server-rendered store admin is available at `/admin`.

## Requirements

- PHP 8.2 or newer with `pdo_mysql`, `mbstring`, `fileinfo`, `openssl`, and sessions enabled
- MySQL 8.0+
- HTTPS in production
- Apache with `mod_rewrite` or an equivalent rewrite to `public/index.php`

## Local setup

1. Create a MySQL database and a restricted database user. Grant that user access only to the store database.
2. Copy `.env.example` to `.env` in this directory and set `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`, `APP_URL`, and the exact `FRONTEND_ORIGINS` allowed to call the API. For the project mounted as `http://localhost/my-nextjs-shop` in Laragon, keep `APP_URL=http://localhost/my-nextjs-shop/backend/public`. If using PHP's local server instead, set `APP_URL=http://127.0.0.1:8080`. In either case use `APP_ENV=local` and `SESSION_SECURE=false` over HTTP so the admin session cookie uses `SameSite=Lax`. Never commit `.env`.
3. From the repository root, apply the numbered SQL migrations: `php backend/bin/migrate.php`. The storefront navigation migration adds starter categories and header links, migration 007 adds configurable product options, purchasable variations, manual-review QR bookings, and four clearly labeled demo products, migration 008 enables free bookings and booking-deposit credit, migrations 009–010 set up the dynamic footer, migration 011 creates product reviews, and migration 012 seeds the admin-managed offer popup setting.
4. Create the first master administrator interactively: `php backend/bin/create-master-admin.php admin@example.com "Store Owner"`. The password is requested through standard input and must be at least 12 characters. No default/demo credentials are created.
   To reset an existing active admin password, run `php backend/bin/reset-admin-password.php admin@example.com` and pipe a new password of at least 12 characters through standard input. Do not put passwords in command arguments or SQL.
5. Point the PHP host's document root to `backend/public`. For a local development server, run `php -S 127.0.0.1:8080 -t backend/public backend/public/index.php` and open `http://127.0.0.1:8080/admin/login`. With Laragon Apache, `http://localhost/admin/login` works when its document root is `backend/public`; when the project is served from a subfolder, use that subfolder's `/admin/login` URL. The admin redirects and form links now preserve the detected app base path instead of forcing `/rudranjali-api/public`.
6. Set `NEXT_PUBLIC_API_BASE_URL` in the Next.js/Vercel project to the API origin plus path, for example `https://api.example.com/api/v1`, then redeploy the frontend. With this project mounted at `http://localhost/my-nextjs-shop` in Laragon, the local value is `http://localhost/my-nextjs-shop/backend/public/api/v1`.

After applying migrations, verify `GET /api/v1/health` and the public catalog/CMS APIs on the PHP/MySQL host. Do not point production settings at a local address.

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
- `GET /api/v1/product-payments/settings`
- `POST /api/v1/product-bookings` and `POST /api/v1/product-bookings/{id}/payment` (manual UPI transaction reference review; a booking is not confirmed until an admin verifies the payment)
- `GET /api/v1/pages/{slug}`
- `GET /api/v1/posts` and `GET /api/v1/posts/{slug}`
- `GET /api/v1/post-categories`
- `GET /api/v1/menus?location=header`
- `GET /api/v1/settings/public`
- `GET /api/v1/footer`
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
- Admin → Product payments controls booking amount, booking-payment ON/OFF, full-payment availability and the static UPI QR. Product-page “Book via WhatsApp” now uses the same booking setting: when booking payments are ON, the customer must start the booking payment and submit its UPI reference before continuing to WhatsApp; when OFF, a free booking is recorded before WhatsApp opens. Turning booking payments OFF affects new bookings only, and full payment remains separately controlled. A confirmed booking deposit is credited toward a later full payment for the same customer, product and variation. Only the remaining balance is requested; the deposit already reserved that stock. Paid UPI bookings still require manual transaction-reference verification. Migration 008 registers the supplied QR and changes the new-booking amount to ₹1 while preserving the current ON/OFF selections.

## Current implementation boundary

The admin UI uses a WordPress-inspired sidebar, content tables, separate list/editor screens, product SEO controls, and edit forms for pages, posts, categories, templates, footer content, product reviews, and the offer popup. Admin → Product reviews lets master/content admins add, edit, date, and delete ratings and written reviews; the customer storefront has no review submission endpoint. Product-card and detail-page averages/counts are computed from those records, and detail pages show a rating breakdown and review list. Admin → Footer Management controls store contact details, brand copy and logo, the copyright line, and unlimited ordered footer sections and items; section/item enable switches immediately control public visibility. The Next.js footer reads the public `GET /api/v1/footer` endpoint without caching. Admin → Offer Popup controls its enable switch, title, text, image, and optional button; an enabled popup appears after four seconds and remains dismissed for the current browser session. Product categories and the Next.js header navigation are editable from their own sidebar views. Category editors include separate card and banner images; the storefront uses the banner image on category pages and falls back to the card image when no banner is selected. Product options under Admin → Product options provide editable dropdown terms for colors, materials and sizes. Each product can have up to 100 color/material/size combinations with independent SKU, price, sale price, stock and image; if no combinations are configured, the product's regular fields are used. Admin → Product payments controls the static merchant QR image, booking amount, booking-payment switch, and full-payment switch. Customers select their variation and amount before scanning the QR, then submit a UPI transaction reference. Static UPI QR payments cannot be automatically verified, so product bookings stay unconfirmed until an administrator checks the transaction and marks it confirmed; confirmation reserves one unit of stock. Four demo products with multiple variations are added by migration 007 and should be replaced or edited before real-world sales. The Homepage sidebar editor controls the existing storefront homepage's hero copy and images, section headings and descriptions, section visibility, and homepage SEO metadata. Its Our Store section accepts up to five photos or direct MP4/WebM videos, with captions and alt text; the Media Library supports those formats within the configured upload limit, while other image pickers remain image-only. Initial Our Store visuals are clearly labeled demo product images and should be replaced with real shop photos or video before being presented as store views. Homepage media in use cannot be deleted. A published CMS page with the slug `home` takes precedence and is edited through Pages & sections instead. Header links can be assigned one submenu parent, producing desktop dropdowns and expandable mobile submenus; Home, published pages, storefront routes, categories, and custom links can be added. Reusable templates support text, textarea, safe rich-text formatting, gallery, select, image, and repeater fields. Rich text permits bold, italic, and safe links; it does not execute HTML. Products, pages, posts, and categories have edit/delete controls; unused media and unassigned templates can also be deleted. Deletion forms use confirmation and CSRF protection. The home page cannot be deleted; deleting a category preserves its products/posts while removing category links; media in use and templates assigned to pages/posts are protected from deletion. Published pages are served by Next.js at `/{slug}`; a page with slug `home` becomes `/`. Blog posts are served at `/blog/{slug}`. Scheduled content appears after its publish time. The CMS renders supported structured blocks and validated storefront color tokens; it does not execute injected JavaScript, custom CSS, or unsanitized HTML. Storefront account/cart/checkout and order/payment workflows are not implemented.

All Products and category storefront pages use responsive filters whose material and Thakur/dress-type choices come from published product data. The product editor exposes material, Thakur/dress type, price, rating, category assignment, and storefront flags so saved catalog data drives those filters. On mobile, filters start collapsed and can be opened from the filter button; product cards remain directly visible below it.
