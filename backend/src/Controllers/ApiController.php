<?php
declare(strict_types=1);

namespace Store\Controllers;

use PDO;
use Store\Core\Auth;
use Store\Core\CacheRevalidator;
use Store\Core\Database;
use Store\Core\Http;
use Store\Core\RateLimiter;
use Store\Core\StockReservations;

final class ApiController
{
    private PDO $db;
    public function __construct() { $this->db = Database::connection(); }

    public function dispatch(string $path): never
    {
        $path = trim($path, '/');
        $parts = $path === '' ? [] : explode('/', $path);
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

        if (($parts[0] ?? '') === 'auth') $this->auth($parts[1] ?? '');
        if (($parts[0] ?? '') === 'public') $this->publicRead($parts[1] ?? '');
        if (($parts[0] ?? '') === 'orders' && count($parts) === 1 && $method === 'POST') $this->createOrder();
        if (($parts[0] ?? '') === 'puja-requests' && count($parts) === 1 && $method === 'POST') $this->createPujaRequest();
        if (($parts[0] ?? '') === 'payments' && ($parts[1] ?? '') === 'submit' && $method === 'POST') $this->submitPayment();
        if (($parts[0] ?? '') === 'admin' && ($parts[1] ?? '') === 'backups' && count($parts) === 2 && $method === 'GET') $this->downloadBackup();
        if (($parts[0] ?? '') === 'admin' && ($parts[1] ?? '') === 'backups' && ($parts[2] ?? '') === 'restore' && $method === 'POST') $this->restoreBackup();
        if (($parts[0] ?? '') === 'admin') $this->admin($parts[1] ?? '', $parts[2] ?? null, $parts[3] ?? null);
        Http::json(['error' => 'Not found'], 404);
    }

    private function auth(string $action): never
    {
        if ($action === 'csrf' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') Http::json(['csrfToken' => Auth::csrf()]);
        if ($action === 'login' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            RateLimiter::enforce('login', 8, 900);
            $data = Http::body();
            $email = Http::requiredString($data, 'email', 190);
            $password = Http::requiredString($data, 'password', 512);
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) Http::json(['error' => 'Invalid email or password'], 422);
            Http::json(['user' => Auth::login($email, $password), 'csrfToken' => Auth::csrf()]);
        }
        if ($action === 'me' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
            $user = Auth::user();
            Http::json(['user' => $user, 'csrfToken' => $user ? Auth::csrf() : null]);
        }
        if ($action === 'logout' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            Auth::requireUser();
            $_SESSION = [];
            if (ini_get('session.use_cookies')) { $p = session_get_cookie_params(); setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'] ?? '', $p['secure'], $p['httponly']); }
            session_destroy();
            Http::json(['ok' => true]);
        }
        Http::json(['error' => 'Not found'], 404);
    }

    private function backupTables(): array
    {
        $tables = $this->db->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        $tables = array_values(array_filter($tables, static fn($table) => is_string($table) && !in_array($table, ['schema_migrations', 'auth_sessions'], true)));
        sort($tables, SORT_STRING);
        return $tables;
    }

    private function downloadBackup(): never
    {
        $user = Auth::requireRole(['owner']);
        $tables = [];
        foreach ($this->backupTables() as $table) {
            $identifier = '`' . str_replace('`', '``', $table) . '`';
            $tables[$table] = $this->db->query("SELECT * FROM {$identifier}")->fetchAll();
        }
        $payload = json_encode(['format' => 'rudranjali-db-backup-v1', 'created_at' => gmdate(DATE_ATOM), 'created_by' => (int)$user['id'], 'tables' => $tables], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="rudranjali-backup-' . gmdate('Y-m-d-His') . '.json"');
        header('Cache-Control: private, no-store, max-age=0');
        header('X-Content-Type-Options: nosniff');
        echo $payload;
        exit;
    }

    private function restoreBackup(): never
    {
        Auth::requireRole(['owner']);
        if (!isset($_FILES['backup']) || !is_array($_FILES['backup'])) Http::json(['error' => 'Choose a backup file'], 422);
        $file = $_FILES['backup'];
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_string($file['tmp_name'] ?? null) || !is_uploaded_file($file['tmp_name'])) Http::json(['error' => 'Backup upload failed'], 422);
        if ((int)($file['size'] ?? 0) < 2 || (int)$file['size'] > 10 * 1024 * 1024) Http::json(['error' => 'Backup must be smaller than 10 MB'], 413);
        $raw = file_get_contents($file['tmp_name']);
        if (!is_string($raw)) Http::json(['error' => 'Unable to read the uploaded backup'], 422);
        try { $backup = json_decode($raw, true, 512, JSON_THROW_ON_ERROR); }
        catch (\JsonException) { Http::json(['error' => 'Backup is not valid JSON'], 422); }
        if (!is_array($backup) || ($backup['format'] ?? null) !== 'rudranjali-db-backup-v1' || !is_array($backup['tables'] ?? null)) Http::json(['error' => 'Unsupported backup format'], 422);

        $expectedTables = $this->backupTables();
        $backupTables = array_keys($backup['tables']);
        sort($backupTables, SORT_STRING);
        if ($backupTables !== $expectedTables) Http::json(['error' => 'Backup tables do not match this database schema'], 422);
        $columnsByTable = [];
        foreach ($expectedTables as $table) {
            if (!is_array($backup['tables'][$table]) || !array_is_list($backup['tables'][$table])) Http::json(['error' => "Invalid rows for {$table}"], 422);
            $identifier = '`' . str_replace('`', '``', $table) . '`';
            $columns = $this->db->query("SHOW COLUMNS FROM {$identifier}")->fetchAll(PDO::FETCH_COLUMN);
            $columnsByTable[$table] = $columns;
            foreach ($backup['tables'][$table] as $row) {
                if (!is_array($row) || array_is_list($row) || array_diff(array_keys($row), $columns)) Http::json(['error' => "Invalid row data for {$table}"], 422);
                foreach ($row as $value) if (is_array($value) || is_object($value)) Http::json(['error' => "Invalid field value in {$table}"], 422);
            }
        }

        $this->db->exec('SET FOREIGN_KEY_CHECKS=0');
        try {
            $this->db->beginTransaction();
            foreach ($expectedTables as $table) {
                $identifier = '`' . str_replace('`', '``', $table) . '`';
                $this->db->exec("DELETE FROM {$identifier}");
            }
            foreach ($expectedTables as $table) {
                $rows = $backup['tables'][$table];
                if (!$rows) continue;
                foreach ($rows as $row) {
                    $rowColumns = array_keys($row);
                    if (!$rowColumns) continue;
                    $quoted = array_map(static fn($column) => '`' . str_replace('`', '``', $column) . '`', $rowColumns);
                    $sql = 'INSERT INTO `' . str_replace('`', '``', $table) . '` (' . implode(',', $quoted) . ') VALUES (' . implode(',', array_fill(0, count($rowColumns), '?')) . ')';
                    $this->db->prepare($sql)->execute(array_values($row));
                }
            }
            $this->db->commit();
        } catch (\Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        } finally {
            $this->db->exec('SET FOREIGN_KEY_CHECKS=1');
        }
        CacheRevalidator::storefront();
        Http::json(['ok' => true, 'message' => 'Backup restored. Sign in again if your account or session changed.']);
    }

    private function publicRead(string $resource): never
    {
        Http::requireMethod('GET');
  $map = [
  'products' => "SELECT p.*, (SELECT JSON_ARRAYAGG(JSON_OBJECT('id',c.id,'name',c.name,'slug',c.slug)) FROM product_categories pc JOIN categories c ON c.id=pc.category_id WHERE pc.product_id=p.id) AS categories, (SELECT JSON_ARRAYAGG(JSON_OBJECT('id',v.id,'name',v.name,'sku',v.sku,'regular_price',v.regular_price,'sale_price',v.sale_price,'stock',v.stock)) FROM product_variants v WHERE v.product_id=p.id AND v.is_active=1) AS variants FROM products p WHERE p.status='published'",
  'categories' => "SELECT c.id,c.name,c.slug,c.description,c.image_url,c.sort_order,(SELECT COUNT(*) FROM product_categories pc JOIN products p ON p.id=pc.product_id WHERE pc.category_id=c.id AND p.status='published') AS product_count FROM categories c WHERE c.is_active=1 ORDER BY c.sort_order,c.name",

            'settings' => 'SELECT setting_key,setting_value FROM settings',
            'pages' => "SELECT id,title,slug,content,sections,seo_title,seo_description,canonical_url,og_image,schema_json,noindex,updated_at FROM pages WHERE status='published' ORDER BY sort_order,title",
            'posts' => "SELECT p.id,p.title,p.slug,p.excerpt,p.content,p.featured_image,p.published_at,p.seo_title,p.seo_description,p.canonical_url,p.noindex,p.updated_at,(SELECT JSON_ARRAYAGG(JSON_OBJECT('id',c.id,'name',c.name,'slug',c.slug)) FROM post_categories pc JOIN categories c ON c.id=pc.category_id WHERE pc.post_id=p.id AND c.is_active=1) AS categories,(SELECT JSON_ARRAYAGG(JSON_OBJECT('id',t.id,'name',t.name,'slug',t.slug)) FROM post_tags pt JOIN tags t ON t.id=pt.tag_id WHERE pt.post_id=p.id AND t.is_active=1) AS tags FROM posts p WHERE p.status='published' ORDER BY p.published_at DESC",
            'tags' => 'SELECT id,name,slug,description FROM tags WHERE is_active=1 ORDER BY name',
            'content-blocks' => "SELECT id,title,slug,content FROM content_blocks WHERE status='published' ORDER BY id",
            'redirects' => 'SELECT source_path,target_url,status_code FROM redirects WHERE is_active=1 ORDER BY id',
            'puja-items' => 'SELECT id,name,category,unit,price,default_quantity,sort_order FROM puja_items WHERE is_active=1 ORDER BY sort_order,name',
            'puja-presets' => 'SELECT id,name,item_ids,sort_order FROM puja_presets WHERE is_active=1 ORDER BY sort_order,name',
        ];
        if (!isset($map[$resource])) Http::json(['error' => 'Not found'], 404);
        $rows = $this->db->query($map[$resource])->fetchAll();
        foreach ($rows as &$row) {
            foreach (['categories','tags','variants','gallery','custom_fields','sections','schema_json','item_ids','social_links','header','footer','navigation_menus','fonts','colors','typography','buttons','seo_defaults','hero'] as $key) if (isset($row[$key]) && is_string($row[$key])) $row[$key] = Database::decode($row[$key], []);
  foreach (['description','excerpt','content','seo_description'] as $key) if (isset($row[$key]) && is_string($row[$key])) $row[$key] = strip_tags($row[$key]);
            if ($resource === 'settings') $row['setting_value'] = Database::decode($row['setting_value']);
            if (isset($row['regular_price'])) $row['regular_price'] = (float)$row['regular_price'];
            if (isset($row['sale_price'])) $row['sale_price'] = $row['sale_price'] === null ? null : (float)$row['sale_price'];
        }
        unset($row);
        if ($resource === 'settings') {
  $publicKeys = ['brand_name','website_name','website_url','website_description','support_message','announcement_bar','hero','logo_url','favicon_url','whatsapp_number','phone_number','email','business_address','business_hours','currency_symbol','social_links','header','footer','navigation_menus','fonts','colors','typography','buttons','seo_defaults','seo_robots','upi_id','upi_account_name','upi_instructions','online_payment_enabled','cod_enabled','shipping_flat_rate','shipping_free_threshold'];
  $settings = [];
  foreach ($rows as $row) if (in_array($row['setting_key'], $publicKeys, true)) $settings[$row['setting_key']] = $row['setting_value'];
  if (empty($settings['online_payment_enabled'])) unset($settings['upi_id'], $settings['upi_account_name']);

            Http::json(['data' => $settings]);
        }
        Http::json(['data' => $rows]);
    }

    private function createOrder(): never
    {
        RateLimiter::enforce('orders', 10, 3600);
        StockReservations::expire($this->db, 100);
        $data = Http::body();
        $name = Http::requiredString($data, 'name', 160);
        $phone = $this->phone($data['phone'] ?? null);
        $whatsapp = isset($data['whatsapp']) ? $this->phone($data['whatsapp']) : $phone;
        $address = $data['address'] ?? null;
        if (!is_array($address)) Http::json(['error' => 'A valid delivery address is required'], 422);
        foreach (['line1'=>240,'city'=>120,'state'=>120,'postalCode'=>16,'country'=>80] as $field=>$maxLength) {
            if (!is_string($address[$field] ?? null) || mb_strlen(trim($address[$field])) < 2 || mb_strlen($address[$field]) > $maxLength) Http::json(['error' => 'Complete all required delivery address fields'], 422);
        }
        if (!preg_match('/^[A-Za-z0-9 -]{3,16}$/', trim($address['postalCode']))) Http::json(['error'=>'Invalid postal code'],422);
        if (isset($address['line2']) && (!is_string($address['line2']) || mb_strlen($address['line2']) > 240)) Http::json(['error'=>'Invalid address line'],422);
        $email = $data['email'] ?? null;
        if ($email !== null && (!is_string($email) || !filter_var($email,FILTER_VALIDATE_EMAIL) || mb_strlen($email)>190)) Http::json(['error'=>'Invalid email address'],422);
        $items = $data['items'] ?? null;
        if (!is_array($items) || count($items) < 1 || count($items) > 20) Http::json(['error' => 'Choose between 1 and 20 products'], 422);
        $method = $data['paymentMethod'] ?? 'cod';
        if (!in_array($method, ['cod','upi'], true)) Http::json(['error' => 'Invalid payment method'], 422);
        $this->assertPaymentEnabled($method);
        $priced = [];
        $subtotal = 0.0;
        $aggregateQuantities = [];
        $this->db->beginTransaction();
        try {
            foreach ($items as $item) {
                $productId = is_array($item) ? filter_var($item['productId'] ?? null, FILTER_VALIDATE_INT) : false;
                if ($productId === false || $productId < 1) Http::json(['error' => 'Invalid product'], 422);
                $qty = filter_var($item['quantity'] ?? null, FILTER_VALIDATE_INT);
                if ($qty === false || $qty < 1 || $qty > 25) Http::json(['error' => 'Quantity must be between 1 and 25'], 422);
                $variantId = $item['variantId'] ?? null;
                if ($variantId !== null && (filter_var($variantId, FILTER_VALIDATE_INT) === false || (int)$variantId < 1)) Http::json(['error' => 'Invalid product variant'], 422);
                $quantityKey = $productId . ':' . ($variantId === null ? 'product' : (string)(int)$variantId);
                $aggregateQuantities[$quantityKey] = ($aggregateQuantities[$quantityKey] ?? 0) + $qty;
                if ($aggregateQuantities[$quantityKey] > 25) Http::json(['error' => 'Combined quantity for a product or variant cannot exceed 25'], 422);
                $stmt = $this->db->prepare("SELECT id,name,slug,regular_price,sale_price,stock,image_url FROM products WHERE id=? AND status='published' FOR UPDATE");
                $stmt->execute([(int)$item['productId']]);
                $product = $stmt->fetch();
                if (!$product) Http::json(['error' => 'A selected product is no longer available'], 409);
                $unitPrice = $product['sale_price'] !== null ? (float)$product['sale_price'] : (float)$product['regular_price'];
                $variantName = null;
                if ($variantId !== null) {
                    $v = $this->db->prepare('SELECT id,name,regular_price,sale_price,stock FROM product_variants WHERE id=? AND product_id=? AND is_active=1 FOR UPDATE');
                    $v->execute([(int)$variantId, (int)$product['id']]);
                    $variant = $v->fetch();
                    if (!$variant) Http::json(['error' => 'Selected variant is unavailable'], 409);
                    $unitPrice = $variant['sale_price'] !== null ? (float)$variant['sale_price'] : (float)$variant['regular_price'];
                    $variantName = $variant['name'];
                    $stockUpdate = $this->db->prepare('UPDATE product_variants SET stock=stock-? WHERE id=? AND stock>=?');
                    $stockUpdate->execute([$qty,(int)$variantId,$qty]);
                } else {
                    $stockUpdate = $this->db->prepare('UPDATE products SET stock=stock-? WHERE id=? AND stock>=?');
                    $stockUpdate->execute([$qty,(int)$product['id'],$qty]);
                }
                if ($stockUpdate->rowCount() !== 1) Http::json(['error' => 'Insufficient stock'], 409);
                $lineTotal = round($unitPrice * $qty, 2);
                $subtotal += $lineTotal;
                if ($subtotal > 100000000) Http::json(['error'=>'Order total exceeds the allowed limit'],422);
                $priced[] = ['productId'=>(int)$product['id'],'name'=>$product['name'],'slug'=>$product['slug'],'image'=>$product['image_url'],'variantId'=>$variantId ? (int)$variantId : null,'variant'=>$variantName,'quantity'=>$qty,'unitPrice'=>$unitPrice,'lineTotal'=>$lineTotal];
            }
            $settings = $this->settings();
            $freeThreshold = $settings['shipping_free_threshold'] ?? null;
            $hasFreeThreshold = $freeThreshold !== null && is_numeric($freeThreshold) && (float)$freeThreshold >= 0;
            $shipping = $hasFreeThreshold && $subtotal >= (float)$freeThreshold
                ? 0.0
                : max(0, (float)($settings['shipping_flat_rate'] ?? 0));
            $total = round($subtotal + $shipping, 2);
            $this->db->prepare('INSERT INTO customers(name,phone,whatsapp,email) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE name=VALUES(name),whatsapp=VALUES(whatsapp),email=COALESCE(VALUES(email),email)')->execute([$name,$phone,$whatsapp,$email ? mb_strtolower($email) : null]);
            $customerQuery=$this->db->prepare('SELECT id FROM customers WHERE phone=?');
            $customerQuery->execute([$phone]);
            $customerId=(int)$customerQuery->fetchColumn();
            $number = 'RA-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(10)));
            $stmt = $this->db->prepare('INSERT INTO orders(order_number,customer_id,address,items,subtotal,shipping,total,payment_method,expires_at) VALUES(?,?,?,?,?,?,?,?,?)');
            $expiresAt = $method === 'upi' ? date('Y-m-d H:i:s',time()+86400) : null;
            $stmt->execute([$number,$customerId,Database::json($address),Database::json($priced),$subtotal,$shipping,$total,$method,$expiresAt]);
            $orderId = (int)$this->db->lastInsertId();
            $this->db->prepare('INSERT INTO payments(order_id,amount,method) VALUES(?,?,?)')->execute([$orderId,$total,$method]);
            $this->db->commit();
        } catch (\Throwable $e) { if ($this->db->inTransaction()) $this->db->rollBack(); throw $e; }
        $upi = $method === 'upi' ? $this->upiUri($number, $total) : null;
        Http::json(['order'=>['id'=>$orderId,'orderNumber'=>$number,'items'=>$priced,'subtotal'=>$subtotal,'shipping'=>$shipping,'total'=>$total,'paymentMethod'=>$method,'paymentStatus'=>'unpaid','status'=>'new'],'upiUri'=>$upi], 201);
    }

    private function createPujaRequest(): never
    {
        RateLimiter::enforce('puja-requests', 10, 3600);
        $data = Http::body();
        $name = Http::requiredString($data, 'name', 160);
        $phone = $this->phone($data['phone'] ?? null);
        $method = $data['paymentMethod'] ?? 'cod';
        if (!in_array($method, ['cod','upi'], true)) Http::json(['error' => 'Invalid payment method'], 422);
        $this->assertPaymentEnabled($method);
        $selections = $data['items'] ?? null;
        if (!is_array($selections) || count($selections) < 1 || count($selections) > 100) Http::json(['error' => 'Select at least one item'], 422);
        $priced = []; $total = 0.0;
        foreach ($selections as $selection) {
            if (!is_array($selection)) Http::json(['error' => 'Invalid puja item selection'], 422);
            $id = filter_var($selection['id'] ?? null, FILTER_VALIDATE_INT);
            $qty = filter_var($selection['quantity'] ?? null, FILTER_VALIDATE_INT);
            if ($id === false || $qty === false || $qty < 1 || $qty > 1000) Http::json(['error' => 'Invalid puja item selection'], 422);
            $q = $this->db->prepare('SELECT id,name,unit,price FROM puja_items WHERE id=? AND is_active=1'); $q->execute([$id]); $item = $q->fetch();
            if (!$item) Http::json(['error' => 'A selected item is unavailable'], 409);
            $price = (float)$item['price']; $line = round($price * $qty,2); $total += $line;
            if ($total > 100000000) Http::json(['error'=>'Puja request total exceeds the allowed limit'],422);
            $priced[] = ['id'=>(int)$item['id'],'name'=>$item['name'],'unit'=>$item['unit'],'quantity'=>$qty,'unitPrice'=>$price,'lineTotal'=>$line];
        }
        $this->db->beginTransaction();
        try {
            $this->db->prepare('INSERT INTO customers(name,phone,whatsapp) VALUES(?,?,?) ON DUPLICATE KEY UPDATE name=VALUES(name),whatsapp=VALUES(whatsapp)')->execute([$name,$phone,$phone]);
            $q=$this->db->prepare('SELECT id FROM customers WHERE phone=?'); $q->execute([$phone]); $customerId=(int)$q->fetchColumn();
            $number='PU-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
            $q=$this->db->prepare('INSERT INTO puja_requests(request_number,customer_id,preset_name,items,total,payment_method) VALUES(?,?,?,?,?,?)');
            $q->execute([$number,$customerId,isset($data['preset']) ? mb_substr((string)$data['preset'],0,160) : null,Database::json($priced),$total,$method]);
            $requestId=(int)$this->db->lastInsertId();
            $this->db->prepare('INSERT INTO payments(puja_request_id,amount,method) VALUES(?,?,?)')->execute([$requestId,$total,$method]);
            $this->db->commit();
        } catch (\Throwable $e) { if ($this->db->inTransaction()) $this->db->rollBack(); throw $e; }
        Http::json(['request'=>['id'=>$requestId,'requestNumber'=>$number,'items'=>$priced,'total'=>$total,'paymentMethod'=>$method,'paymentStatus'=>'unpaid','status'=>'new'],'upiUri'=>$method==='upi'?$this->upiUri($number,$total):null],201);
    }

    private function submitPayment(): never
    {
        RateLimiter::enforce('payment-submit', 6, 3600);
        $contentType = strtolower($_SERVER['CONTENT_TYPE'] ?? '');
        $data = str_starts_with($contentType, 'multipart/form-data') ? $_POST : Http::body();
        $orderNumber=Http::requiredString($data,'orderNumber',40);
        $utr=Http::requiredString($data,'utr',120);
        if (!preg_match('/^[A-Za-z0-9-]{6,120}$/',$utr)) Http::json(['error'=>'Invalid transaction reference'],422);
        $id=(int)($data['orderId'] ?? 0);
        $this->db->beginTransaction();
        try {
            $q=$this->db->prepare("SELECT id,expires_at FROM orders WHERE order_number=? AND payment_method='upi' AND payment_status IN ('unpaid','rejected') AND order_status<>'cancelled' FOR UPDATE");
            $q->execute([$orderNumber]); $order=$q->fetch(); $orderId=(int)($order['id']??0);
            if ($orderId && $order['expires_at'] !== null && strtotime($order['expires_at']) <= time()) {
                StockReservations::release($this->db,$orderId);
                $this->db->prepare("UPDATE orders SET order_status='cancelled' WHERE id=?")->execute([$orderId]);
                $this->db->commit();
                Http::json(['error'=>'This order has expired. Please place a new order.'],410);
            }
            $pujaId=0;
            if (!$orderId) { $q=$this->db->prepare("SELECT id FROM puja_requests WHERE request_number=? AND payment_method='upi' AND payment_status IN ('unpaid','rejected') FOR UPDATE"); $q->execute([$orderNumber]); $pujaId=(int)$q->fetchColumn(); }
            if (!$orderId && !$pujaId) Http::json(['error'=>'Order not found or payment already submitted'],404);
            if ($id && $id !== $orderId && $id !== $pujaId) Http::json(['error'=>'Order reference mismatch'],422);
            $duplicate=$this->db->prepare('SELECT id FROM payments WHERE upi_transaction_id=? LIMIT 1');
            $duplicate->execute([$utr]);
            if ($duplicate->fetch()) Http::json(['error'=>'This transaction reference has already been submitted'],409);
            $screenshotMediaId=null;
            $upload=$_FILES['screenshot']??null;
            if (is_array($upload) && ($upload['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE) {
                $screenshotMediaId=(new MediaController())->storePaymentEvidence($upload);
            }
            $q=$this->db->prepare('UPDATE payments SET upi_transaction_id=?,screenshot_media_id=COALESCE(?,screenshot_media_id),status=\'submitted\',rejection_reason=NULL WHERE ' . ($orderId?'order_id':'puja_request_id') . '=? AND status IN (\'unpaid\',\'rejected\')');
            $q->execute([$utr,$screenshotMediaId,$orderId ?: $pujaId]);
            if (!$q->rowCount()) Http::json(['error'=>'Payment could not be submitted'],409);
            $table=$orderId?'orders':'puja_requests'; $recordId=$orderId ?: $pujaId;
            $this->db->prepare("UPDATE {$table} SET payment_status='submitted' WHERE id=?")->execute([$recordId]);
            $this->db->commit();
        } catch (\Throwable $e) { if ($this->db->inTransaction()) $this->db->rollBack(); throw $e; }
        Http::json(['ok'=>true,'status'=>'submitted','message'=>'Payment submitted for manual verification']);
    }

    private function admin(string $resource, ?string $id, ?string $action): never
    {
        $user=Auth::requireRole(['owner','admin','editor','staff']);
        if ($resource==='media') (new MediaController())->dispatch($id,$action);
        if ($resource==='overview' && ($_SERVER['REQUEST_METHOD']??'GET')==='GET') {
            $this->onlyRoles($user,['owner','admin','editor']);
            $counts=[];
            foreach (['products','pages','posts','orders','customers','puja_requests','payments'] as $table) $counts[$table]=(int)$this->db->query("SELECT COUNT(*) FROM {$table}")->fetchColumn();
            $counts['new_orders']=(int)$this->db->query("SELECT COUNT(*) FROM orders WHERE order_status='new'")->fetchColumn();
            $counts['pending_payments']=(int)$this->db->query("SELECT COUNT(*) FROM payments WHERE status='submitted'")->fetchColumn();
            Http::json(['data'=>$counts]);
        }
        if ($resource==='payments' && $id && $action==='verify' && ($_SERVER['REQUEST_METHOD']??'')==='POST') {
            $this->onlyRoles($user,['owner','admin']); Auth::requireUser();
            $data=Http::body(); $status=$data['status']??'';
            if (!in_array($status,['verified','rejected'],true)) Http::json(['error'=>'Invalid payment status'],422);
            $this->db->beginTransaction();
            try {
                $q=$this->db->prepare('SELECT id,order_id,puja_request_id,status FROM payments WHERE id=? FOR UPDATE'); $q->execute([(int)$id]); $payment=$q->fetch();
                if (!$payment || $payment['status']!=='submitted') Http::json(['error'=>'Only submitted payments can be reviewed'],409);
                $reason=$status==='rejected'?Http::requiredString($data,'reason',500):null;
                $this->db->prepare('UPDATE payments SET status=?,verified_by=?,verified_at=NOW(),rejection_reason=? WHERE id=?')->execute([$status,$user['id'],$reason,(int)$id]);
                if ($payment['order_id']) $this->db->prepare('UPDATE orders SET payment_status=? WHERE id=?')->execute([$status,$payment['order_id']]);
                if ($payment['puja_request_id']) $this->db->prepare('UPDATE puja_requests SET payment_status=? WHERE id=?')->execute([$status,$payment['puja_request_id']]);
                $this->log($user,'payment.'.$status,'payments',$id);
                $this->db->commit();
            } catch (\Throwable $e) { if ($this->db->inTransaction()) $this->db->rollBack(); throw $e; }
            Http::json(['ok'=>true,'status'=>$status]);
        }
        if ($resource==='payments' && $id && $action==='collect' && ($_SERVER['REQUEST_METHOD']??'')==='POST') {
            $this->onlyRoles($user,['owner','admin']); Auth::requireUser();
            $this->db->beginTransaction();
            try {
                $q=$this->db->prepare('SELECT id,order_id,puja_request_id,method,status FROM payments WHERE id=? FOR UPDATE');
                $q->execute([(int)$id]); $payment=$q->fetch();
                if (!$payment || $payment['method']!=='cod' || $payment['status']!=='unpaid') Http::json(['error'=>'Only unpaid COD payments can be recorded as collected'],409);
                $this->db->prepare('UPDATE payments SET status=\'verified\',verified_by=?,verified_at=NOW() WHERE id=?')->execute([$user['id'],(int)$id]);
                if ($payment['order_id']) $this->db->prepare('UPDATE orders SET payment_status=\'verified\' WHERE id=?')->execute([$payment['order_id']]);
                if ($payment['puja_request_id']) $this->db->prepare('UPDATE puja_requests SET payment_status=\'verified\' WHERE id=?')->execute([$payment['puja_request_id']]);
                $this->log($user,'payment.cod_collected','payments',$id); $this->db->commit();
            } catch (\Throwable $e) { if ($this->db->inTransaction()) $this->db->rollBack(); throw $e; }
            Http::json(['ok'=>true,'status'=>'verified']);
        }
        if ($resource==='orders' && $id && $action==='status' && ($_SERVER['REQUEST_METHOD']??'')==='PATCH') {
            $this->onlyRoles($user,['owner','admin','staff']); Auth::requireUser();
            $data=Http::body(); $status=$data['status']??'';
            if (!in_array($status,['new','confirmed','processing','shipped','delivered','completed','cancelled'],true)) Http::json(['error'=>'Invalid order status'],422);
            $this->db->beginTransaction();
            try {
                $q=$this->db->prepare('SELECT order_status FROM orders WHERE id=? FOR UPDATE'); $q->execute([(int)$id]); $orderStatus=$q->fetchColumn();
                if ($orderStatus===false) Http::json(['error'=>'Order not found'],404);
                if ($status==='cancelled' && in_array($orderStatus,['shipped','delivered','completed'],true)) Http::json(['error'=>'Shipped or completed orders cannot be cancelled'],409);
                if ($status==='cancelled') StockReservations::release($this->db,(int)$id);
                $this->db->prepare('UPDATE orders SET order_status=? WHERE id=?')->execute([$status,(int)$id]);
                $this->log($user,'order.status','orders',$id); $this->db->commit();
            } catch (\\Throwable $error) { if ($this->db->inTransaction()) $this->db->rollBack(); throw $error; }
            Http::json(['ok'=>true]);
        }
        if ($resource==='puja-requests' && $id && $action==='status' && ($_SERVER['REQUEST_METHOD']??'')==='PATCH') {
            $this->onlyRoles($user,['owner','admin','staff']); Auth::requireUser();
            $data=Http::body(); $status=$data['status']??'';
            if (!in_array($status,['new','confirmed','processing','shipped','delivered','completed','cancelled'],true)) Http::json(['error'=>'Invalid request status'],422);
            $q=$this->db->prepare('UPDATE puja_requests SET order_status=? WHERE id=?'); $q->execute([$status,(int)$id]);
            if (!$q->rowCount()) Http::json(['error'=>'Puja request not found'],404);
            $this->log($user,'puja_request.status','puja-requests',$id); Http::json(['ok'=>true]);
        }
        if (in_array($resource, ['orders','customers','payments','activity','puja-requests','users'], true) && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
            $this->onlyRoles($user, ['owner','admin','editor','staff']);
            if (in_array($resource, ['orders','puja-requests'], true)) $this->onlyRoles($user, ['owner','admin','staff']);
            if (in_array($resource, ['payments','customers','activity','users'], true)) $this->onlyRoles($user, ['owner','admin']);
            $limit=max(1,min(100,(int)($_GET['limit']??50)));
            $queries=[
                'orders'=>"SELECT o.id,o.order_number,o.customer_id,c.name AS customer_name,c.phone,o.address,o.items,o.subtotal,o.shipping,o.total,o.payment_method,o.payment_status,o.order_status,o.created_at,o.updated_at FROM orders o JOIN customers c ON c.id=o.customer_id ORDER BY o.created_at DESC LIMIT {$limit}",
                'customers'=>"SELECT c.id,c.name,c.phone,c.whatsapp,c.email,c.created_at,(SELECT COUNT(*) FROM orders o WHERE o.customer_id=c.id) AS order_count FROM customers c ORDER BY c.created_at DESC LIMIT {$limit}",
                'payments'=>"SELECT p.id,p.order_id,p.puja_request_id,COALESCE(o.order_number,pr.request_number) AS order_number,c.name AS customer_name,c.phone,p.amount,p.method,p.upi_transaction_id,p.screenshot_media_id,p.status,p.verified_by,p.verified_at,p.rejection_reason,p.created_at FROM payments p LEFT JOIN orders o ON o.id=p.order_id LEFT JOIN puja_requests pr ON pr.id=p.puja_request_id LEFT JOIN customers c ON c.id=COALESCE(o.customer_id,pr.customer_id) ORDER BY p.created_at DESC LIMIT {$limit}",
                'activity'=>"SELECT a.id,a.action,a.resource,a.resource_id,a.ip_address,a.created_at,u.name AS user_name FROM activity_logs a LEFT JOIN users u ON u.id=a.user_id ORDER BY a.created_at DESC LIMIT {$limit}",
                'puja-requests'=>"SELECT p.id,p.request_number,p.customer_id,c.name AS customer_name,c.phone,p.preset_name,p.items,p.total,p.payment_method,p.payment_status,p.order_status,p.created_at FROM puja_requests p JOIN customers c ON c.id=p.customer_id ORDER BY p.created_at DESC LIMIT {$limit}",
                'users'=>"SELECT id,name,email,role,is_active,created_at,updated_at FROM users ORDER BY id ASC LIMIT {$limit}",
            ];
            $rows=$this->db->query($queries[$resource])->fetchAll();
            foreach ($rows as &$row) foreach (['address','items'] as $key) if (isset($row[$key]) && is_string($row[$key])) $row[$key]=Database::decode($row[$key],[]);
            Http::json(['data'=>$rows]);
        }
        if ($resource==='users' && in_array($_SERVER['REQUEST_METHOD']??'GET',['POST','PATCH'],true)) {
            $this->onlyRoles($user,['owner']); Auth::requireUser(); $data=Http::body();
            if (($_SERVER['REQUEST_METHOD']??'')==='POST') {
                $name=Http::requiredString($data,'name',160); $email=Http::requiredString($data,'email',190); $password=Http::requiredString($data,'password',512);
                if (!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($password)<14) Http::json(['error'=>'Use a valid email and a password with at least 14 characters'],422);
                $role=$data['role']??'staff'; if (!in_array($role,['admin','editor','staff'],true)) Http::json(['error'=>'Invalid role'],422);
                $q=$this->db->prepare('INSERT INTO users(name,email,password_hash,role) VALUES(?,?,?,?)'); $q->execute([$name,mb_strtolower($email),password_hash($password,PASSWORD_DEFAULT),$role]);
                $newId=(int)$this->db->lastInsertId(); $this->log($user,'user.create','users',(string)$newId); Http::json(['id'=>$newId],201);
            }
            if (!$id) Http::json(['error'=>'User id is required'],400);
            if ((int)$id===(int)$user['id']) Http::json(['error'=>'You cannot change your own role or account status here'],409);
            $role=$data['role']??null; $active=$data['is_active']??null;
            if ($role!==null&&!in_array($role,['admin','editor','staff'],true)) Http::json(['error'=>'Invalid role'],422);
            if ($active!==null&&!in_array($active,[0,1,false,true],true)) Http::json(['error'=>'Invalid account status'],422);
            $q=$this->db->prepare('UPDATE users SET role=COALESCE(?,role),is_active=COALESCE(?,is_active) WHERE id=? AND role<>\'owner\''); $q->execute([$role,$active===null?null:(int)$active,(int)$id]);
            if (!$q->rowCount()) Http::json(['error'=>'User not found or protected owner account'],404);
            $this->log($user,'user.update','users',$id); Http::json(['ok'=>true]);
        }
        if ($resource==='reports' && ($_SERVER['REQUEST_METHOD']??'GET')==='GET') {
            $this->onlyRoles($user,['owner','admin']);
            $summary=$this->db->query("SELECT COUNT(*) AS order_count,COALESCE(SUM(total),0) AS gross_revenue,COALESCE(SUM(CASE WHEN payment_status='verified' THEN total ELSE 0 END),0) AS verified_revenue,COUNT(CASE WHEN order_status='new' THEN 1 END) AS new_orders FROM orders WHERE created_at>=DATE_SUB(NOW(),INTERVAL 30 DAY)")->fetch();
            $seo=$this->db->query("SELECT (SELECT COUNT(*) FROM products WHERE status='published' AND (seo_title IS NULL OR TRIM(seo_title)='' OR seo_description IS NULL OR TRIM(seo_description)='')) AS products_missing_seo,(SELECT COUNT(*) FROM pages WHERE status='published' AND (seo_title IS NULL OR TRIM(seo_title)='' OR seo_description IS NULL OR TRIM(seo_description)='')) AS pages_missing_seo,(SELECT COUNT(*) FROM posts WHERE status='published' AND (seo_title IS NULL OR TRIM(seo_title)='' OR seo_description IS NULL OR TRIM(seo_description)='')) AS posts_missing_seo")->fetch();
            Http::json(['data'=>['period'=>'30 days','summary'=>$summary,'seo'=>$seo]]);
        }
        $resourceMap=[
            'products'=>['table'=>'products','fields'=>['name','slug','description','excerpt','sku','regular_price','sale_price','stock','status','image_url','gallery','size_guide_url','category_ids','material','is_bestseller','is_new_arrival','is_combo','thakur_type','seo_title','seo_description','canonical_url','noindex','custom_fields'],'roles'=>['owner','admin','editor']],
            'categories'=>['table'=>'categories','fields'=>['name','slug','description','image_url','sort_order','is_active'],'roles'=>['owner','admin','editor']],
            'variants'=>['table'=>'product_variants','fields'=>['product_id','name','sku','regular_price','sale_price','stock','image_url','is_active','sort_order'],'roles'=>['owner','admin','editor']],
            'pages'=>['table'=>'pages','fields'=>['title','slug','content','sections','status','seo_title','seo_description','canonical_url','og_image','schema_json','noindex','sort_order'],'roles'=>['owner','admin','editor']],
            'posts'=>['table'=>'posts','fields'=>['title','slug','excerpt','content','featured_image','status','published_at','seo_title','seo_description','canonical_url','noindex','category_ids','tag_ids'],'roles'=>['owner','admin','editor']],
            'tags'=>['table'=>'tags','fields'=>['name','slug','description','is_active'],'roles'=>['owner','admin','editor']],
            'content-blocks'=>['table'=>'content_blocks','fields'=>['title','slug','content','status'],'roles'=>['owner','admin','editor']],
            'puja-items'=>['table'=>'puja_items','fields'=>['name','category','unit','price','default_quantity','is_active','sort_order'],'roles'=>['owner','admin','editor']],
            'puja-presets'=>['table'=>'puja_presets','fields'=>['name','item_ids','is_active','sort_order'],'roles'=>['owner','admin','editor']],
            'redirects'=>['table'=>'redirects','fields'=>['source_path','target_url','status_code','is_active'],'roles'=>['owner','admin']],
            'menus'=>['table'=>'menus','fields'=>['name','location','items'],'roles'=>['owner','admin','editor']],
        ];
        if ($resource==='settings') { $this->settingsAdmin($user); }
        if (!isset($resourceMap[$resource])) Http::json(['error'=>'Not found'],404);
        $config=$resourceMap[$resource]; $this->onlyRoles($user,$config['roles']); $table=$config['table'];
        if ($resource==='orders' || $resource==='customers' || $resource==='payments' || $resource==='activity') Http::json(['error'=>'Read-only or unsupported resource'],403);
        $method=$_SERVER['REQUEST_METHOD']??'GET';
        if ($method==='GET' && !$id) {
            $limit=max(1,min(100,(int)($_GET['limit']??50))); $offset=max(0,(int)($_GET['offset']??0));
            $rows=$this->db->query("SELECT * FROM {$table} ORDER BY id DESC LIMIT {$limit} OFFSET {$offset}")->fetchAll();
            foreach ($rows as &$row) foreach (['gallery','custom_fields','sections','schema_json','item_ids','items'] as $key) if (isset($row[$key])) $row[$key]=Database::decode($row[$key],[]);
            unset($row);
            if ($resource==='products' && $rows) {
                $ids=array_map(static fn($row)=>(int)$row['id'],$rows);
                $links=$this->db->prepare('SELECT product_id,category_id FROM product_categories WHERE product_id IN ('.implode(',',array_fill(0,count($ids),'?')).')');
                $links->execute($ids); $categoriesByProduct=[];
                foreach ($links->fetchAll() as $link) $categoriesByProduct[(int)$link['product_id']][]=(int)$link['category_id'];
                foreach ($rows as &$row) $row['category_ids']=$categoriesByProduct[(int)$row['id']]??[];
                unset($row);
            }
            if ($resource==='posts' && $rows) {
                $ids=array_map(static fn($row)=>(int)$row['id'],$rows);
                $placeholders=implode(',',array_fill(0,count($ids),'?'));
                $links=$this->db->prepare("SELECT post_id,category_id FROM post_categories WHERE post_id IN ({$placeholders})"); $links->execute($ids); $categoriesByPost=[];
                foreach ($links->fetchAll() as $link) $categoriesByPost[(int)$link['post_id']][]=(int)$link['category_id'];
                $links=$this->db->prepare("SELECT post_id,tag_id FROM post_tags WHERE post_id IN ({$placeholders})"); $links->execute($ids); $tagsByPost=[];
                foreach ($links->fetchAll() as $link) $tagsByPost[(int)$link['post_id']][]=(int)$link['tag_id'];
                foreach ($rows as &$row) { $row['category_ids']=$categoriesByPost[(int)$row['id']]??[]; $row['tag_ids']=$tagsByPost[(int)$row['id']]??[]; }
                unset($row);
            }
            Http::json(['data'=>$rows,'limit'=>$limit,'offset'=>$offset]);
        }
        if ($method==='GET' && $id) {
            $q=$this->db->prepare("SELECT * FROM {$table} WHERE id=?"); $q->execute([(int)$id]); $row=$q->fetch(); if (!$row) Http::json(['error'=>'Not found'],404);
            foreach (['gallery','custom_fields','sections','schema_json','item_ids','items'] as $key) if (isset($row[$key])) $row[$key]=Database::decode($row[$key],[]);
            if ($resource==='products') { $links=$this->db->prepare('SELECT category_id FROM product_categories WHERE product_id=?'); $links->execute([(int)$id]); $row['category_ids']=array_map('intval',$links->fetchAll(PDO::FETCH_COLUMN)); }
            if ($resource==='posts') {
                $links=$this->db->prepare('SELECT category_id FROM post_categories WHERE post_id=?'); $links->execute([(int)$id]); $row['category_ids']=array_map('intval',$links->fetchAll(PDO::FETCH_COLUMN));
                $links=$this->db->prepare('SELECT tag_id FROM post_tags WHERE post_id=?'); $links->execute([(int)$id]); $row['tag_ids']=array_map('intval',$links->fetchAll(PDO::FETCH_COLUMN));
            }
            Http::json(['data'=>$row]);
        }
        if ($method==='POST' || $method==='PATCH') {
            Auth::requireUser(); $data=Http::body(); $values=[]; $categoryIds=null; $postCategoryIds=null; $postTagIds=null;
            $requiredFields = match ($resource) {
                'products' => ['name','slug','regular_price'],
                'categories' => ['name','slug'],
                'variants' => ['product_id','name','regular_price'],
                'pages','posts','content-blocks' => ['title','slug'],
                'tags' => ['name','slug'],
                'puja-items' => ['name','price'],
                'puja-presets' => ['name','item_ids'],
                'menus' => ['name','location','items'],
                'redirects' => ['source_path','target_url'],
                default => [],
            };
            if ($method==='POST') foreach ($requiredFields as $field) {
                if (!array_key_exists($field,$data) || $data[$field]===null || (is_string($data[$field]) && trim($data[$field])==='')) Http::json(['error'=>"{$field} is required"],422);
            }
            foreach ($config['fields'] as $field) if (array_key_exists($field,$data)) {
                $value=$data[$field];
                if ($resource==='products' && $field==='category_ids') {
                    if (!is_array($value) || count($value)>100) Http::json(['error'=>'category_ids must be a list of at most 100 category IDs'],422);
                    $categoryIds=[];
                    foreach ($value as $categoryId) {
                        if (filter_var($categoryId,FILTER_VALIDATE_INT)===false || (int)$categoryId<1) Http::json(['error'=>'Invalid product category ID'],422);
                        $categoryIds[]=(int)$categoryId;
                    }
                    $categoryIds=array_values(array_unique($categoryIds));
                    if ($categoryIds) {
                        $check=$this->db->prepare('SELECT COUNT(*) FROM categories WHERE is_active=1 AND id IN ('.implode(',',array_fill(0,count($categoryIds),'?')).')');
                        $check->execute($categoryIds);
                        if ((int)$check->fetchColumn()!==count($categoryIds)) Http::json(['error'=>'One or more selected categories are unavailable'],422);
                    }
                    continue;
                }
                if ($resource==='posts' && in_array($field,['category_ids','tag_ids'],true)) {
                    if (!is_array($value) || count($value)>100) Http::json(['error'=>"{$field} must be a list of at most 100 IDs"],422);
                    $ids=[];
                    foreach ($value as $taxonomyId) {
                        if (filter_var($taxonomyId,FILTER_VALIDATE_INT)===false || (int)$taxonomyId<1) Http::json(['error'=>"Invalid {$field} value"],422);
                        $ids[]=(int)$taxonomyId;
                    }
                    $ids=array_values(array_unique($ids));
                    $taxonomyTable=$field==='category_ids'?'categories':'tags';
                    if ($ids) {
                        $check=$this->db->prepare("SELECT COUNT(*) FROM {$taxonomyTable} WHERE is_active=1 AND id IN (".implode(',',array_fill(0,count($ids),'?')).')');
                        $check->execute($ids);
                        if ((int)$check->fetchColumn()!==count($ids)) Http::json(['error'=>"One or more selected {$field} are unavailable"],422);
                    }
                    if ($field==='category_ids') $postCategoryIds=$ids; else $postTagIds=$ids;
                    continue;
                }
                if (in_array($field,['gallery','custom_fields','sections','schema_json','item_ids','items'],true)) {
                    if (!is_array($value)) Http::json(['error'=>"{$field} must be structured data"],422);
                    $value=Database::json($value);
                }
                if (in_array($field,['name','title','slug','description','excerpt','content','sku','status','image_url','size_guide_url','material','thakur_type','seo_title','seo_description','canonical_url','og_image','featured_image','unit','category','source_path','target_url','location','role','published_at'],true) && $value!==null && !is_string($value)) Http::json(['error'=>"{$field} must be a string"],422);
                if ($field==='slug' && (!is_string($value)||!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/',$value))) Http::json(['error'=>'Slug must use lowercase letters, numbers, and hyphens'],422);
                if (in_array($field,['regular_price','sale_price','price','default_quantity'],true) && $value!==null && (!is_numeric($value)||(float)$value<0)) Http::json(['error'=>'Price and quantity values must be non-negative numbers'],422);
                if (in_array($field,['stock','sort_order','product_id','is_active','is_bestseller','is_new_arrival','is_combo','noindex','status_code'],true) && $value!==null && filter_var($value,FILTER_VALIDATE_INT)===false) Http::json(['error'=>"{$field} must be an integer"],422);
                if (in_array($field,['is_active','is_bestseller','is_new_arrival','is_combo','noindex'],true) && !in_array((int)$value,[0,1],true)) Http::json(['error'=>"{$field} must be 0 or 1"],422);
                if ($field==='status' && !in_array($value,['draft','published','archived'],true)) Http::json(['error'=>'Invalid content status'],422);
                if (is_string($value) && mb_strlen($value)>100000) Http::json(['error'=>'Field is too large'],422);
                $values[$field]=$value;
            }
            if (!$values && $categoryIds===null) Http::json(['error'=>'No allowed fields supplied'],422);
            if ($resource==='products' && (array_key_exists('regular_price',$values)||array_key_exists('sale_price',$values))) {
                $existing=['regular_price'=>0,'sale_price'=>null];
                if ($method==='PATCH' && $id) { $q=$this->db->prepare('SELECT regular_price,sale_price FROM products WHERE id=?'); $q->execute([(int)$id]); $existing=$q->fetch()?:$existing; }
                $regular=(float)($values['regular_price']??$existing['regular_price']);
                $sale=$values['sale_price']??$existing['sale_price'];
                if ($sale!==null && (float)$sale >= $regular) Http::json(['error'=>'Sale price must be lower than regular price'],422);
            }
            if ($resource==='redirects') {
                if (isset($values['source_path']) && (!str_starts_with($values['source_path'],'/') || str_starts_with($values['source_path'],'//') || str_contains($values['source_path'],'\\') || str_contains($values['source_path'],'?') || str_contains($values['source_path'],'#') || preg_match('/[\\x00-\\x1f]/',$values['source_path']))) Http::json(['error'=>'Redirect source must be a local path without a query or fragment'],422);
                if (isset($values['target_url']) && !(str_starts_with($values['target_url'],'/') && !str_starts_with($values['target_url'],'//') && !str_contains($values['target_url'],'\\') || filter_var($values['target_url'],FILTER_VALIDATE_URL) && in_array(parse_url($values['target_url'],PHP_URL_SCHEME),['http','https'],true))) Http::json(['error'=>'Redirect target must be a local path or HTTP(S) URL'],422);
                if (isset($values['status_code']) && !in_array((int)$values['status_code'],[301,302,307,308],true)) Http::json(['error'=>'Redirect status must be 301, 302, 307, or 308'],422);
            }
            if ($method==='PATCH' && !$id) Http::json(['error'=>'Record id is required'],400);
            $this->db->beginTransaction();
            try {
                if ($method==='POST') {
                    $columns=array_keys($values); $sql='INSERT INTO '.$table.' (`'.implode('`,`',$columns).'`) VALUES ('.implode(',',array_fill(0,count($columns),'?')).')';
                    $this->db->prepare($sql)->execute(array_values($values)); $recordId=(int)$this->db->lastInsertId();
                } else {
                    $recordId=(int)$id;
                    if ($values) {
                        $sets=implode(',',array_map(static fn($field)=>"`{$field}`=?",array_keys($values))); $q=$this->db->prepare("UPDATE {$table} SET {$sets} WHERE id=?"); $q->execute([...array_values($values),$recordId]);
                    } else {
                        $q=$this->db->prepare("SELECT id FROM {$table} WHERE id=?"); $q->execute([$recordId]);
                        if (!$q->fetch()) Http::json(['error'=>'Not found'],404);
                    }
                }
                if ($resource==='products' && $categoryIds!==null) $this->syncProductCategories($recordId,$categoryIds);
                if ($resource==='posts' && ($postCategoryIds!==null || $postTagIds!==null)) $this->syncPostTaxonomy($recordId,$postCategoryIds,$postTagIds);
                $this->log($user,$method==='POST'?'create':'update',$resource,(string)$recordId);
                $this->db->commit();
            } catch (\Throwable $error) { if ($this->db->inTransaction()) $this->db->rollBack(); throw $error; }
            CacheRevalidator::storefront();
            Http::json($method==='POST'?['id'=>$recordId]:['ok'=>true],$method==='POST'?201:200);
        }
        if ($method==='DELETE' && $id) {
            Auth::requireUser(); if (!in_array($resource,['products','categories','pages','posts','tags','content-blocks','puja-items','puja-presets','redirects','menus'],true)) Http::json(['error'=>'Delete not allowed'],403);
            $q=$this->db->prepare("DELETE FROM {$table} WHERE id=?"); $q->execute([(int)$id]); if (!$q->rowCount()) Http::json(['error'=>'Not found'],404);
            $this->log($user,'delete',$resource,$id); CacheRevalidator::storefront(); Http::json(['ok'=>true]);
        }
        Http::json(['error'=>'Method not allowed'],405);
    }

    private function syncProductCategories(int $productId, array $categoryIds): void
    {
        $this->db->prepare('DELETE FROM product_categories WHERE product_id=?')->execute([$productId]);
        if (!$categoryIds) return;
        $insert=$this->db->prepare('INSERT INTO product_categories(product_id,category_id) VALUES(?,?)');
        foreach ($categoryIds as $categoryId) $insert->execute([$productId,$categoryId]);
    }

    private function syncPostTaxonomy(int $postId, ?array $categoryIds, ?array $tagIds): void
    {
        if ($categoryIds !== null) {
            $this->db->prepare('DELETE FROM post_categories WHERE post_id=?')->execute([$postId]);
            $insert=$this->db->prepare('INSERT INTO post_categories(post_id,category_id) VALUES(?,?)');
            foreach ($categoryIds as $categoryId) $insert->execute([$postId,$categoryId]);
        }
        if ($tagIds !== null) {
            $this->db->prepare('DELETE FROM post_tags WHERE post_id=?')->execute([$postId]);
            $insert=$this->db->prepare('INSERT INTO post_tags(post_id,tag_id) VALUES(?,?)');
            foreach ($tagIds as $tagId) $insert->execute([$postId,$tagId]);
        }
    }

    private function settingsAdmin(array $user): never
    {
        $this->onlyRoles($user,['owner','admin']);
        $method=$_SERVER['REQUEST_METHOD']??'GET';
        if ($method==='GET') Http::json(['data'=>$this->settings()]);
        if ($method==='PATCH') {
            Auth::requireUser(); $data=Http::body(); $allowed=['brand_name','website_name','website_url','website_description','support_message','announcement_bar','hero','logo_url','favicon_url','whatsapp_number','phone_number','email','business_address','business_hours','currency_symbol','social_links','header','footer','navigation_menus','fonts','colors','typography','buttons','seo_defaults','payment_settings','upi_id','upi_account_name','upi_qr_url','upi_instructions','online_payment_enabled','cod_enabled','shipping_flat_rate','shipping_free_threshold','seo_robots','page_sections'];
            if (count($data)>100) Http::json(['error'=>'Too many settings supplied'],422);
            foreach ($data as $key=>$value) {
                if (!in_array($key,$allowed,true)) continue;
                if (in_array($key,['brand_name','website_name','website_url','website_description','support_message','announcement_bar','logo_url','favicon_url','whatsapp_number','phone_number','email','business_address','business_hours','currency_symbol','upi_id','upi_account_name','upi_qr_url','upi_instructions'],true) && !is_string($value)) Http::json(['error'=>"{$key} must be a string"],422);
                if (in_array($key,['social_links','header','footer','navigation_menus','fonts','colors','typography','buttons','seo_defaults','payment_settings','seo_robots','hero','page_sections'],true) && !is_array($value)) Http::json(['error'=>"{$key} must be structured data"],422);
                if (in_array($key,['online_payment_enabled','cod_enabled'],true) && !is_bool($value)) Http::json(['error'=>"{$key} must be boolean"],422);
                if (in_array($key,['shipping_flat_rate','shipping_free_threshold'],true) && $value!==null && (!is_numeric($value)||(float)$value<0)) Http::json(['error'=>"{$key} must be a non-negative number"],422);
                if (is_string($value) && mb_strlen($value)>10000) Http::json(['error'=>"{$key} is too long"],422);
            }
            $this->db->beginTransaction();
            try { $stmt=$this->db->prepare('INSERT INTO settings(setting_key,setting_value) VALUES(?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)');
                foreach ($data as $key=>$value) { if (!in_array($key,$allowed,true)) continue; $stmt->execute([$key,Database::json($value)]); }
                $this->log($user,'settings.update','settings',null); $this->db->commit(); CacheRevalidator::storefront();
            } catch (\Throwable $e) { if ($this->db->inTransaction()) $this->db->rollBack(); throw $e; }
            Http::json(['ok'=>true,'data'=>$this->settings()]);
        }
        Http::json(['error'=>'Method not allowed'],405);
    }

    private function assertPaymentEnabled(string $method): void
    {
        $settings=$this->settings();
        $key=$method==='upi'?'online_payment_enabled':'cod_enabled';
        if (empty($settings[$key])) Http::json(['error'=>'This payment method is currently unavailable'],409);
        if ($method==='upi' && (!is_string($settings['upi_id']??null) || !preg_match('/^[A-Za-z0-9._-]{2,256}@[A-Za-z0-9.-]{2,64}$/',$settings['upi_id']))) Http::json(['error'=>'UPI is not configured yet'],409);
    }
    private function settings(): array
    {
        $rows=$this->db->query('SELECT setting_key,setting_value FROM settings')->fetchAll(); $out=[];
        foreach ($rows as $row) $out[$row['setting_key']]=Database::decode($row['setting_value']); return $out;
    }
    private function upiUri(string $reference,float $amount): ?string
    {
        $settings=$this->settings(); $upi=$settings['upi_id']??null;
        if (!is_string($upi)||!preg_match('/^[A-Za-z0-9._-]{2,256}@[A-Za-z0-9.-]{2,64}$/',$upi)) return null;
        $name=is_string($settings['upi_account_name']??null)?$settings['upi_account_name']:'Store';
        return 'upi://pay?'.http_build_query(['pa'=>$upi,'pn'=>$name,'am'=>number_format($amount,2,'.',''),'cu'=>'INR','tn'=>'Order '.$reference,'tr'=>$reference],'','&',PHP_QUERY_RFC3986);
    }
    private function phone(mixed $value): string
    {
        if (!is_string($value)) Http::json(['error'=>'Invalid phone number'],422);
        $phone=preg_replace('/[\s()+-]/','',$value);
        if (!preg_match('/^[0-9]{10,15}$/',$phone)) Http::json(['error'=>'Phone number must contain 10 to 15 digits'],422);
        return $phone;
    }
    private function onlyRoles(array $user,array $roles): void { if (!in_array($user['role'],$roles,true)) Http::json(['error'=>'Insufficient permissions'],403); }
    private function log(array $user,string $action,string $resource,?string $id): void
    {
        $q=$this->db->prepare('INSERT INTO activity_logs(user_id,action,resource,resource_id,ip_address) VALUES(?,?,?,?,?)');
        $q->execute([$user['id'],$action,$resource,$id,$_SERVER['REMOTE_ADDR']??null]);
    }
}
