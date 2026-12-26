<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

final class ProductRepository
{
    public function __construct(private readonly PDO $db) {}

    public static function create(): self
    {
        return new self(Database::connection());
    }

    public function list(array $filters = []): array
    {
        $where = ["p.status = 'published'"];
        $values = [];
        if (!empty($filters['search'])) {
            $where[] = '(p.name LIKE ? OR p.short_description LIKE ?)';
            $term = '%' . mb_substr((string)$filters['search'], 0, 120) . '%';
            $values[] = $term;
            $values[] = $term;
        }
        foreach (['is_bestseller' => 'bestseller', 'is_new_arrival' => 'newArrival', 'is_combo' => 'combo', 'is_featured' => 'featured'] as $column => $key) {
            if (!empty($filters[$key])) $where[] = "p.$column = 1";
        }
        if (!empty($filters['material'])) {
            $where[] = 'LOWER(p.material) = LOWER(?)';
            $values[] = mb_substr((string)$filters['material'], 0, 120);
        }
        if (!empty($filters['category'])) {
            $where[] = 'EXISTS (SELECT 1 FROM product_categories pc JOIN categories c ON c.id = pc.category_id WHERE pc.product_id = p.id AND c.slug = ? AND c.is_active = 1)';
            $values[] = mb_substr((string)$filters['category'], 0, 190);
        }
        $page = max(1, min(10000, (int)($filters['page'] ?? 1)));
        $perPage = max(1, min(100, (int)($filters['perPage'] ?? 24)));
        $base = 'FROM products p WHERE ' . implode(' AND ', $where);
        $count = $this->db->prepare('SELECT COUNT(*) ' . $base);
        $count->execute($values);
        $total = (int)$count->fetchColumn();
        $statement = $this->db->prepare('SELECT p.* ' . $base . ' ORDER BY p.is_featured DESC, p.created_at DESC LIMIT ' . $perPage . ' OFFSET ' . (($page - 1) * $perPage));
        $statement->execute($values);
        return ['products' => array_map(fn(array $row) => $this->hydrate($row), $statement->fetchAll()), 'total' => $total, 'page' => $page, 'perPage' => $perPage];
    }

    public function findBySlug(string $slug): ?array
    {
        $statement = $this->db->prepare("SELECT * FROM products WHERE slug = ? AND status = 'published' LIMIT 1");
        $statement->execute([$slug]);
        $row = $statement->fetch();
        return $row ? $this->hydrate($row) : null;
    }

    private function hydrate(array $row): array
    {
        $categoryQuery = $this->db->prepare('SELECT c.id, c.name, c.slug FROM categories c JOIN product_categories pc ON pc.category_id = c.id WHERE pc.product_id = ? AND c.is_active = 1 ORDER BY c.sort_order');
        $categoryQuery->execute([$row['id']]);
        $imageQuery = $this->db->prepare('SELECT image_url AS url, COALESCE(alt_text, ?) AS alt FROM product_images WHERE product_id = ? ORDER BY sort_order, id');
        $imageQuery->execute([$row['name'], $row['id']]);
        $row['id'] = (int)$row['id'];
        $row['price'] = (float)$row['price'];
        $row['salePrice'] = $row['sale_price'] !== null ? (float)$row['sale_price'] : null;
        $row['size_guide'] = $row['size_guide_url'] ?? null;
        $row['thakur_type'] = $row['thakur_type'] ?? null;
        $row['rating'] = $row['rating'] !== null ? (float)$row['rating'] : null;
        $row['title'] = $row['name'];
        $row['excerpt'] = (string)($row['short_description'] ?? '');
        $row['description'] = nl2br(htmlspecialchars((string)($row['description'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
        $row['image'] = (string)($row['image_url'] ?? '/images/brand.webp');
        $row['gallery'] = $imageQuery->fetchAll();
        $row['categories'] = $categoryQuery->fetchAll();
        $row['isBestseller'] = (bool)$row['is_bestseller'];
        $row['isNewArrival'] = (bool)$row['is_new_arrival'];
        $row['isCombo'] = (bool)$row['is_combo'];
        unset($row['image_url'], $row['short_description'], $row['is_bestseller'], $row['is_new_arrival'], $row['is_combo'], $row['status']);
        return $row;
    }
}
