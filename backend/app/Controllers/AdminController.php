<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Middleware\AdminGuard;
use PDO;

final class AdminController
{
    public static function loginForm(): never
    {
        if (!empty($_SESSION['admin']['id'])) Response::redirect('/admin');
        $_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
        $csrf = self::e($_SESSION['csrf_token']);
        Response::html('<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Store Admin · Sign in</title><style>' . self::styles() . '</style><body class="login-page"><form class="login-card" method="post" action="' . Response::url('/admin/login') . '"><div class="brand-mark">R</div><p class="eyebrow">RUDRANJALI STORE</p><h1>Admin sign in</h1><p class="muted">Manage your store content and orders.</p><input type="hidden" name="_csrf" value="' . $csrf . '"><label>Email<input required type="email" name="email" autocomplete="username"></label><label>Password<input required type="password" name="password" autocomplete="current-password"></label>' . (!empty($_SESSION['login_error']) ? '<p class="error">' . self::e((string)$_SESSION['login_error']) . '</p>' : '') . '<button class="button" type="submit">Continue to dashboard</button></form></body></html>');
    }

    public static function login(Request $request): never
    {
        $submitted = (string)($request->body['_csrf'] ?? '');
        $expected = (string)($_SESSION['csrf_token'] ?? '');
        if ($expected === '' || !hash_equals($expected, $submitted)) {
            $_SESSION['login_error'] = 'Session expired. Refresh and try again.';
            Response::redirect('/admin/login');
        }
        $db = Database::connection();
        if (!self::allowLogin($db)) {
            $_SESSION['login_error'] = 'Too many attempts. Please wait and try again.';
            Response::redirect('/admin/login');
        }
        $email = filter_var(trim((string)($request->body['email'] ?? '')), FILTER_VALIDATE_EMAIL);
        $password = (string)($request->body['password'] ?? '');
        if (!$email || strlen($password) > 4096) {
            $_SESSION['login_error'] = 'Email or password is incorrect.';
            Response::redirect('/admin/login');
        }
        $statement = $db->prepare('SELECT id, name, email, password_hash, role, is_active FROM admins WHERE email = ? LIMIT 1');
        $statement->execute([$email]);
        $admin = $statement->fetch();
        if (!$admin || !(bool)$admin['is_active'] || !password_verify($password, $admin['password_hash'])) {
            $_SESSION['login_error'] = 'Email or password is incorrect.';
            Response::redirect('/admin/login');
        }
        session_regenerate_id(true);
        unset($admin['password_hash']);
        $_SESSION['admin'] = $admin;
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        unset($_SESSION['login_error'], $_SESSION['login_attempts']);
        $db->prepare('UPDATE admins SET last_login_at = NOW() WHERE id = ?')->execute([$admin['id']]);
        Response::redirect('/admin');
    }

    public static function logout(Request $request): never
    {
        $submitted = (string)($request->body['_csrf'] ?? '');
        if (!hash_equals((string)($_SESSION['csrf_token'] ?? ''), $submitted)) Response::redirect('/admin');
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();
        Response::redirect('/admin/login');
    }

    public static function dashboard(): never
    {
        $admin = $_SESSION['admin'] ?? null;
        if (!$admin || empty($admin['id'])) Response::redirect('/admin/login');
        $db = Database::connection();
        $metrics = [
            'products' => (int)$db->query('SELECT COUNT(*) FROM products')->fetchColumn(),
            'published' => (int)$db->query("SELECT COUNT(*) FROM products WHERE status = 'published'")->fetchColumn(),
            'bookings' => (int)$db->query("SELECT COUNT(*) FROM bookings WHERE status = 'pending'")->fetchColumn(),
            'pages' => (int)$db->query("SELECT COUNT(*) FROM pages WHERE status = 'published'")->fetchColumn(),
        ];
        $products = $db->query('SELECT id, name, sku, price, stock, status, updated_at FROM products ORDER BY updated_at DESC LIMIT 12')->fetchAll();
        $bookings = $db->query('SELECT id, customer_name, phone, booking_type, status, created_at FROM bookings ORDER BY created_at DESC LIMIT 8')->fetchAll();
        $csrf = self::e((string)($_SESSION['csrf_token'] ?? ''));
        $nav = '<a class="nav-link active" href="' . Response::url('/admin') . '">Overview</a>'
            . '<a class="nav-link" href="' . Response::url('/admin?view=products') . '">Products</a>'
            . '<a class="nav-link" href="' . Response::url('/admin?view=bookings') . '">Bookings</a>'
            . '<a class="nav-link" href="' . Response::url('/admin?view=pages') . '">Pages & sections</a>'
            . '<a class="nav-link" href="' . Response::url('/admin?view=media') . '">Media library</a>'
            . '<a class="nav-link" href="' . Response::url('/admin?view=settings') . '">Store settings</a>';
        $productRows = '';
        foreach ($products as $product) {
            $productRows .= '<tr><td><strong>' . self::e($product['name']) . '</strong><small>' . self::e($product['sku'] ?? 'No SKU') . '</small></td><td>₹' . number_format((float)$product['price'], 2) . '</td><td>' . (int)$product['stock'] . '</td><td><span class="pill">' . self::e($product['status']) . '</span></td></tr>';
        }
        $bookingRows = '';
        foreach ($bookings as $booking) {
            $bookingRows .= '<tr><td>#' . (int)$booking['id'] . ' · ' . self::e($booking['customer_name']) . '<small>' . self::e($booking['phone']) . '</small></td><td>' . self::e($booking['booking_type']) . '</td><td><span class="pill">' . self::e($booking['status']) . '</span></td></tr>';
        }
        $productForm = '<form class="inline-form" method="post" action="' . Response::url('/admin/products') . '"><input type="hidden" name="_csrf" value="' . $csrf . '"><input required name="name" placeholder="Product name"><input required name="price" type="number" min="0" step="0.01" placeholder="Price"><input name="sku" placeholder="SKU"><button class="button" type="submit">Add product</button></form>';
        Response::html('<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Store Admin · Dashboard</title><style>' . self::styles() . '</style><body><div class="shell"><aside class="sidebar"><div class="brand"><div class="brand-mark">R</div><div><strong>Rudranjali</strong><small>STORE CONTROL</small></div></div><nav>' . $nav . '</nav><div class="sidebar-bottom"><span class="avatar">' . self::e(mb_strtoupper(mb_substr($admin['name'], 0, 1))) . '</span><div class="admin-name"><strong>' . self::e($admin['name']) . '</strong><small>' . self::e(str_replace('_', ' ', $admin['role'])) . '</small></div><form method="post" action="' . Response::url('/admin/logout') . '"><input type="hidden" name="_csrf" value="' . $csrf . '"><button class="logout" type="submit" aria-label="Sign out">↗</button></form></div></aside><main class="main"><header class="topbar"><div><p class="eyebrow">STORE CONTROL CENTER</p><h1>Good day, ' . self::e(explode(' ', $admin['name'])[0]) . '</h1></div><a class="store-link" href="https://rudranjalistore.vercel.app" target="_blank" rel="noopener">View storefront ↗</a></header><section class="metric-grid">' . self::metric('Catalog items', $metrics['products'], 'Products in your store') . self::metric('Live products', $metrics['published'], 'Visible in the storefront') . self::metric('Open bookings', $metrics['bookings'], 'Waiting for your review') . self::metric('Published pages', $metrics['pages'], 'CMS pages live now') . '</section><section class="panel"><div class="panel-heading"><div><p class="eyebrow">CATALOG</p><h2>Recently updated products</h2></div><a href="' . Response::url('/admin?view=products') . '">View all →</a></div>' . $productForm . '<div class="table-wrap"><table><thead><tr><th>Product</th><th>Price</th><th>Stock</th><th>Status</th></tr></thead><tbody>' . ($productRows ?: '<tr><td colspan="4" class="empty">No products yet. Add your first catalog item above.</td></tr>') . '</tbody></table></div></section><section class="panel"><div class="panel-heading"><div><p class="eyebrow">CUSTOMER REQUESTS</p><h2>Latest bookings</h2></div><a href="' . Response::url('/admin?view=bookings') . '">View bookings →</a></div><div class="table-wrap"><table><thead><tr><th>Customer</th><th>Type</th><th>Status</th></tr></thead><tbody>' . ($bookingRows ?: '<tr><td colspan="3" class="empty">No bookings received yet.</td></tr>') . '</tbody></table></div></section></main></div></body></html>');
    }

    public static function saveProduct(Request $request): never
    {
        $admin = $_SESSION['admin'] ?? null;
        if (!$admin || !in_array($admin['role'], ['master_admin', 'content_admin'], true)) Response::html('Forbidden', 403);
        $csrf = (string)($request->body['_csrf'] ?? '');
        if (!hash_equals((string)($_SESSION['csrf_token'] ?? ''), $csrf)) Response::html('Session expired. Return to the dashboard and try again.', 419);
        $name = trim((string)($request->body['name'] ?? ''));
        $price = filter_var($request->body['price'] ?? null, FILTER_VALIDATE_FLOAT);
        if ($name === '' || mb_strlen($name) > 220 || $price === false || $price < 0 || $price > 100000000) Response::html('Product name and a valid price are required.', 422);
        $slug = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '-', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name) ?: $name), '-'));
        $slug = mb_substr($slug ?: bin2hex(random_bytes(6)), 0, 220);
        $sku = trim((string)($request->body['sku'] ?? '')) ?: null;
        $db = Database::connection();
        $insert = $db->prepare("INSERT INTO products (name, slug, sku, price, status) VALUES (?, ?, ?, ?, 'draft')");
        $insert->execute([$name, $slug, $sku, $price]);
        $db->prepare("INSERT INTO audit_logs (admin_id, action, resource_type, resource_id, ip_address) VALUES (?, 'product.created', 'product', ?, ?)")->execute([$admin['id'], (string)$db->lastInsertId(), $_SERVER['REMOTE_ADDR'] ?? null]);
        Response::redirect('/admin?view=products');
    }

    public static function loginApi(Request $request): never
    {
        $email = filter_var(trim((string)($request->body['email'] ?? '')), FILTER_VALIDATE_EMAIL);
        $password = (string)($request->body['password'] ?? '');
        if (!$email || strlen($password) > 4096) Response::json(['error' => 'invalid_credentials'], 401);
        $db = Database::connection();
        if (!self::allowLogin($db)) Response::json(['error' => 'too_many_attempts'], 429);
        $statement = $db->prepare('SELECT id, name, email, password_hash, role, is_active FROM admins WHERE email = ? LIMIT 1');
        $statement->execute([$email]);
        $admin = $statement->fetch();
        if (!$admin || !(bool)$admin['is_active'] || !password_verify($password, $admin['password_hash'])) Response::json(['error' => 'invalid_credentials'], 401);
        session_regenerate_id(true);
        unset($admin['password_hash']);
        $_SESSION['admin'] = $admin;
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        $db->prepare('UPDATE admins SET last_login_at = NOW() WHERE id = ?')->execute([$admin['id']]);
        Response::json(['admin' => $admin, 'csrfToken' => $_SESSION['csrf_token']]);
    }

    public static function me(): never
    {
        $admin = AdminGuard::requireRole();
        Response::json(['admin' => $admin, 'csrfToken' => $_SESSION['csrf_token'] ?? null]);
    }

    public static function productsApi(Request $request): never
    {
        AdminGuard::requireRole(['master_admin', 'content_admin']);
        $rows = Database::connection()->query('SELECT id, name, slug, sku, price, sale_price AS salePrice, stock, status, updated_at AS updatedAt FROM products ORDER BY updated_at DESC LIMIT 200')->fetchAll();
        Response::json(['products' => $rows]);
    }

    public static function createProductApi(Request $request): never
    {
        $admin = AdminGuard::requireRole(['master_admin', 'content_admin']);
        AdminGuard::verifyCsrf($request);
        $name = trim((string)($request->body['name'] ?? ''));
        $price = filter_var($request->body['price'] ?? null, FILTER_VALIDATE_FLOAT);
        $slug = strtolower(trim((string)($request->body['slug'] ?? '')));
        if ($name === '' || mb_strlen($name) > 220 || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) || $price === false || $price < 0) Response::json(['error' => 'validation_error'], 422);
        $db = Database::connection();
        $statement = $db->prepare("INSERT INTO products (name, slug, sku, short_description, description, price, sale_price, stock, material, size, color, image_url, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $statement->execute([$name, $slug, $request->body['sku'] ?? null, $request->body['shortDescription'] ?? null, $request->body['description'] ?? null, $price, $request->body['salePrice'] ?? null, max(0, (int)($request->body['stock'] ?? 0)), $request->body['material'] ?? null, $request->body['size'] ?? null, $request->body['color'] ?? null, $request->body['image'] ?? null, in_array($request->body['status'] ?? '', ['draft','published','archived'], true) ? $request->body['status'] : 'draft']);
        $id = (int)$db->lastInsertId();
        $db->prepare("INSERT INTO audit_logs (admin_id, action, resource_type, resource_id, ip_address) VALUES (?, 'product.created', 'product', ?, ?)")->execute([$admin['id'], (string)$id, $_SERVER['REMOTE_ADDR'] ?? null]);
        Response::json(['id' => $id], 201);
    }

    private static function allowLogin(PDO $db): bool
    {
        $ipHash = hash('sha256', (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
        $statement = $db->prepare('INSERT INTO admin_login_rate_limits (ip_hash, attempts, window_started_at) VALUES (?, 1, NOW()) ON DUPLICATE KEY UPDATE attempts = IF(window_started_at < NOW() - INTERVAL 15 MINUTE, 1, attempts + 1), window_started_at = IF(window_started_at < NOW() - INTERVAL 15 MINUTE, NOW(), window_started_at)');
        $statement->execute([$ipHash]);
        $check = $db->prepare('SELECT attempts FROM admin_login_rate_limits WHERE ip_hash = ?');
        $check->execute([$ipHash]);
        return (int)$check->fetchColumn() <= 8;
    }

    private static function metric(string $label, int $value, string $detail): string
    {
        return '<article class="metric"><span>' . self::e($label) . '</span><strong>' . number_format($value) . '</strong><small>' . self::e($detail) . '</small></article>';
    }

    private static function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function styles(): string
    {
        return ' :root{--wine:#772237;--orange:#ed701d;--ink:#281c20;--muted:#83777a;--line:#eee6e5;--paper:#fff;--wash:#faf7f6}*{box-sizing:border-box}body{margin:0;background:var(--wash);color:var(--ink);font:15px/1.5 system-ui,-apple-system,Segoe UI,sans-serif}.shell{min-height:100vh;display:flex}.sidebar{width:250px;position:fixed;inset:0 auto 0 0;background:#fff;border-right:1px solid var(--line);padding:28px 18px;display:flex;flex-direction:column}.brand{display:flex;align-items:center;gap:12px;padding:0 10px 34px}.brand strong{display:block;color:var(--wine);font-family:Georgia,serif;font-size:17px}.brand small,.admin-name small{display:block;color:var(--muted);font-size:10px;letter-spacing:.12em}.brand-mark{width:38px;height:38px;border-radius:12px;background:var(--wine);color:white;display:grid;place-items:center;font-family:Georgia,serif;font-size:22px}.sidebar nav{display:grid;gap:7px}.nav-link{padding:11px 12px;border-radius:9px;color:#5d4c51;text-decoration:none;font-weight:600;font-size:13px}.nav-link:hover,.nav-link.active{background:#f7ebed;color:var(--wine)}.sidebar-bottom{margin-top:auto;padding:16px 4px 0;border-top:1px solid var(--line);display:flex;align-items:center;gap:10px}.avatar{width:34px;height:34px;display:grid;place-items:center;background:#f5e9e9;color:var(--wine);font-weight:700;border-radius:50%}.admin-name{flex:1;min-width:0}.admin-name strong{font-size:12px}.admin-name small{text-transform:capitalize;letter-spacing:.03em}.logout{border:0;background:transparent;color:var(--muted);font-size:20px;cursor:pointer}.main{margin-left:250px;width:calc(100% - 250px);max-width:1450px;padding:36px 44px 60px}.topbar,.panel-heading{display:flex;align-items:center;justify-content:space-between;gap:18px}.topbar{margin-bottom:28px}.eyebrow{margin:0;color:var(--orange);font-weight:800;font-size:10px;letter-spacing:.15em}.topbar h1{font:700 32px/1.2 Georgia,serif;color:var(--wine);margin:7px 0}.store-link,.panel-heading>a{color:var(--wine);font-weight:700;text-decoration:none;font-size:13px}.metric-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:15px;margin-bottom:22px}.metric,.panel{background:var(--paper);border:1px solid var(--line);border-radius:13px}.metric{padding:20px}.metric span,.metric small{display:block;color:var(--muted);font-size:12px}.metric strong{display:block;font:700 30px Georgia,serif;color:var(--wine);margin:10px 0 4px}.panel{padding:22px;margin-bottom:18px}.panel-heading{margin-bottom:18px}.panel-heading h2{margin:4px 0 0;font:700 20px Georgia,serif;color:var(--wine)}.inline-form{display:flex;gap:9px;margin-bottom:15px}.inline-form input,.login-card input{min-width:0;padding:11px 12px;border:1px solid var(--line);border-radius:8px;background:white;font:inherit}.inline-form input:first-of-type{flex:1}.button{border:0;border-radius:8px;background:var(--wine);color:#fff;padding:11px 16px;font-weight:700;cursor:pointer}.button:hover{background:#5f1c2d}.table-wrap{overflow:auto}table{border-collapse:collapse;width:100%;text-align:left}th{font-size:10px;letter-spacing:.1em;color:var(--muted);font-weight:700}td,th{padding:12px 10px;border-bottom:1px solid var(--line);font-size:13px}td small{display:block;color:var(--muted);font-size:11px;margin-top:3px}.pill{display:inline-block;padding:4px 9px;border-radius:20px;background:#f8eee9;color:#9b5325;font-size:10px;font-weight:700;text-transform:capitalize}.empty{text-align:center;color:var(--muted);padding:28px}.login-page{min-height:100vh;display:grid;place-items:center;background:linear-gradient(145deg,#f8eeec,#fff)}.login-card{width:min(420px,calc(100% - 32px));background:white;border:1px solid var(--line);border-radius:18px;padding:34px;box-shadow:0 18px 60px #48222b12}.login-card .brand-mark{margin-bottom:23px}.login-card h1{font:700 28px Georgia,serif;color:var(--wine);margin:7px 0}.muted{color:var(--muted);margin:0 0 24px}.login-card label{display:grid;gap:7px;font-size:12px;font-weight:700;margin:15px 0}.login-card input{width:100%}.login-card .button{width:100%;margin-top:10px}.error{color:#a32323;font-size:12px}@media(max-width:900px){.sidebar{width:205px}.main{margin-left:205px;width:calc(100% - 205px);padding:28px 22px}.metric-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}@media(max-width:640px){.shell{display:block}.sidebar{position:static;width:100%;height:auto;padding:14px}.brand{padding:0 4px 12px}.sidebar nav{display:flex;overflow:auto}.nav-link{white-space:nowrap}.sidebar-bottom{display:none}.main{margin:0;padding:22px 14px;width:100%}.topbar h1{font-size:26px}.metric-grid{gap:9px}.metric{padding:14px}.metric strong{font-size:25px}.panel{padding:15px}.inline-form{flex-wrap:wrap}.inline-form input{flex:1 1 100%}}';
    }
}
