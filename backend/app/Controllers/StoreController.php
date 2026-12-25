<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Repositories\ProductRepository;

final class StoreController
{
    public static function products(Request $request): never
    {
        Response::json(ProductRepository::create()->list([
            'search' => $request->query['search'] ?? '',
            'category' => $request->query['category'] ?? '',
            'material' => $request->query['material'] ?? '',
            'bestseller' => filter_var($request->query['bestseller'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'newArrival' => filter_var($request->query['new'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'combo' => filter_var($request->query['combo'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'featured' => filter_var($request->query['featured'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'page' => $request->query['page'] ?? 1,
            'perPage' => $request->query['perPage'] ?? 24,
        ]));
    }

    public static function product(Request $request, array $params): never
    {
        $product = ProductRepository::create()->findBySlug($params['slug']);
        if (!$product) Response::json(['error' => 'not_found'], 404);
        Response::json(['product' => $product]);
    }

    public static function variants(Request $request, array $params): never
    {
        $db = Database::connection();
        $product = $db->prepare('SELECT variation_group FROM products WHERE slug = ? AND status = \'published\' LIMIT 1');
        $product->execute([$params['slug']]);
        $group = $product->fetchColumn();
        if ($group === false) Response::json(['error' => 'not_found'], 404);
        if (!$group) Response::json(['variants' => []]);
        $variants = $db->prepare("SELECT size, slug FROM products WHERE variation_group = ? AND status = 'published' AND size IS NOT NULL ORDER BY price, id");
        $variants->execute([$group]);
        Response::json(['variants' => $variants->fetchAll()]);
    }

    public static function pujaPresets(Request $request): never
    {
        $rows = Database::connection()->query('SELECT name, slug, item_slugs AS items, sort_order AS sortOrder FROM puja_presets WHERE is_active = 1 ORDER BY sort_order, id')->fetchAll();
        foreach ($rows as &$row) $row['items'] = json_decode((string)$row['items'], true) ?: [];
        Response::json(['presets' => $rows]);
    }

    public static function categories(Request $request): never
    {
        $statement = Database::connection()->query('SELECT c.id, c.name, c.slug, c.description, c.image_url AS image, c.sort_order, COUNT(p.id) AS count FROM categories c LEFT JOIN product_categories pc ON pc.category_id = c.id LEFT JOIN products p ON p.id = pc.product_id AND p.status = \'published\' WHERE c.is_active = 1 GROUP BY c.id ORDER BY c.sort_order, c.name');
        Response::json(['categories' => $statement->fetchAll()]);
    }

    public static function category(Request $request, array $params): never
    {
        $query = Database::connection()->prepare('SELECT id, name, slug, description, image_url AS image FROM categories WHERE slug = ? AND is_active = 1 LIMIT 1');
        $query->execute([$params['slug']]);
        $category = $query->fetch();
        if (!$category) Response::json(['error' => 'not_found'], 404);
        $products = ProductRepository::create()->list(['category' => $params['slug'], 'perPage' => $request->query['perPage'] ?? 100]);
        Response::json(['category' => $category, ...$products]);
    }

    public static function pujaItems(Request $request): never
    {
        $db = Database::connection();
        $statement = $db->prepare('SELECT id, bengali_name AS bengaliName, english_name AS name, slug, category, description, image_url AS image, default_unit AS unit, default_quantity AS quantity, available_units AS units FROM puja_items WHERE is_active = 1 AND (? = \'\' OR category = ?) AND (? = \'\' OR english_name LIKE ? OR bengali_name LIKE ?) ORDER BY sort_order, id LIMIT 500');
        $search = mb_substr((string)($request->query['search'] ?? ''), 0, 100);
        $category = mb_substr((string)($request->query['category'] ?? ''), 0, 140);
        $like = '%' . $search . '%';
        $statement->execute([$category, $category, $search, $like, $like]);
        $items = $statement->fetchAll();
        foreach ($items as &$item) {
            $item['id'] = (int)$item['id'];
            $item['quantity'] = (float)$item['quantity'];
            $item['units'] = json_decode((string)$item['units'], true) ?: [$item['unit']];
        }
        Response::json(['items' => $items]);
    }

    public static function page(Request $request, array $params): never
    {
        $statement = Database::connection()->prepare("SELECT id, title, slug, template, featured_image AS featuredImage, seo_title AS seoTitle, meta_description AS metaDescription, canonical_url AS canonicalUrl, noindex, content_json FROM pages WHERE slug = ? AND status = 'published' AND (publish_at IS NULL OR publish_at <= NOW()) LIMIT 1");
        $statement->execute([$params['slug']]);
        $page = $statement->fetch();
        if (!$page) Response::json(['error' => 'not_found'], 404);
        $sections = Database::connection()->prepare('SELECT id, section_type AS type, label, content_json AS content, sort_order AS sortOrder FROM page_sections WHERE page_id = ? AND is_enabled = 1 ORDER BY sort_order');
        $sections->execute([$page['id']]);
        $page['sections'] = array_map(static function (array $section): array {
            $section['content'] = json_decode((string)$section['content'], true) ?: [];
            return $section;
        }, $sections->fetchAll());
        $page['content'] = json_decode((string)$page['content_json'], true) ?: [];
        unset($page['content_json']);
        Response::json(['page' => $page]);
    }

    public static function homepage(Request $request): never
    {
        $products = ProductRepository::create();
        $db = Database::connection();
        $settings = $db->query('SELECT setting_key, setting_value FROM website_settings WHERE is_public = 1')->fetchAll();
        $settings = array_column(array_map(static function (array $row): array {
            return ['key' => $row['setting_key'], 'value' => json_decode((string)$row['setting_value'], true)];
        }, $settings), 'value', 'key');
        $sections = $db->query("SELECT id, section_type AS type, label, content_json AS content, sort_order AS sortOrder FROM page_sections s JOIN pages p ON p.id = s.page_id WHERE p.slug = 'home' AND p.status = 'published' AND s.is_enabled = 1 ORDER BY s.sort_order")->fetchAll();
        foreach ($sections as &$section) $section['content'] = json_decode((string)$section['content'], true) ?: [];
        Response::json([
            'sections' => $sections,
            'categories' => $db->query('SELECT id, name, slug, description, image_url AS image FROM categories WHERE is_active = 1 ORDER BY sort_order')->fetchAll(),
            'featuredProducts' => $products->list(['featured' => true, 'perPage' => 12])['products'],
            'settings' => $settings,
        ]);
    }

    public static function publicSettings(Request $request): never
    {
        $rows = Database::connection()->query('SELECT setting_key, setting_value FROM website_settings WHERE is_public = 1')->fetchAll();
        $settings = [];
        foreach ($rows as $row) $settings[$row['setting_key']] = json_decode((string)$row['setting_value'], true);
        Response::json(['settings' => $settings]);
    }

    public static function menus(Request $request): never
    {
        $location = mb_substr((string)($request->query['location'] ?? 'header'), 0, 80);
        $db = Database::connection();
        $query = $db->prepare('SELECT id FROM menus WHERE location = ? AND is_active = 1 LIMIT 1');
        $query->execute([$location]);
        $menuId = $query->fetchColumn();
        if (!$menuId) Response::json(['items' => []]);
        $items = $db->prepare('SELECT id, parent_id AS parentId, label, url, sort_order AS sortOrder FROM menu_items WHERE menu_id = ? AND is_active = 1 ORDER BY sort_order');
        $items->execute([$menuId]);
        Response::json(['items' => $items->fetchAll()]);
    }
}
