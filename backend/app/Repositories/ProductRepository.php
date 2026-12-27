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
        $statement = $this->db->prepare($this->productSelect() . ' WHERE ' . implode(' AND ', $where) . ' ORDER BY p.is_featured DESC, p.created_at DESC LIMIT ' . $perPage . ' OFFSET ' . (($page - 1) * $perPage));
        $statement->execute($values);
        return ['products' => array_map(fn(array $row) => $this->hydrate($row), $statement->fetchAll()), 'total' => $total, 'page' => $page, 'perPage' => $perPage];
    }

    public function findBySlug(string $slug): ?array
    {
        $statement = $this->db->prepare($this->productSelect() . " WHERE p.slug = ? AND p.status = 'published' LIMIT 1");
        $statement->execute([$slug]);
        $row = $statement->fetch();
        return $row ? $this->hydrate($row, true) : null;
    }

    private function hydrate(array $row, bool $includeVariations = false): array
    {
        $categoryQuery = $this->db->prepare('SELECT c.id, c.name, c.slug FROM categories c JOIN product_categories pc ON pc.category_id = c.id WHERE pc.product_id = ? AND c.is_active = 1 ORDER BY c.sort_order');
        $categoryQuery->execute([$row['id']]);
        $imageQuery = $this->db->prepare('SELECT image_url AS url, COALESCE(alt_text, ?) AS alt FROM product_images WHERE product_id = ? ORDER BY sort_order, id');
        $imageQuery->execute([$row['name'], $row['id']]);
        $row['variations'] = [];
        if ($includeVariations) {
            $variationQuery = $this->db->prepare('SELECT id, sku, color, material, size, price, sale_price AS salePrice, stock, image_url AS image FROM product_variations WHERE product_id = ? AND is_active = 1 ORDER BY price, id');
            $variationQuery->execute([$row['id']]);
            $row['variations'] = array_map(static function (array $variation): array {
                $variation['id'] = (int)$variation['id'];
                $variation['price'] = (float)$variation['price'];
                $variation['salePrice'] = $variation['salePrice'] !== null ? (float)$variation['salePrice'] : null;
                $variation['stock'] = (int)$variation['stock'];
                return $variation;
            }, $variationQuery->fetchAll());
            $reviewsQuery = $this->db->prepare('SELECT id, reviewer_name AS reviewerName, title, body, rating, review_date AS reviewDate FROM product_reviews WHERE product_id = ? ORDER BY review_date DESC, id DESC LIMIT 50');
            $reviewsQuery->execute([$row['id']]);
            $row['reviews'] = $reviewsQuery->fetchAll();
            foreach ($row['reviews'] as &$review) {
                $review['id'] = (int)$review['id'];
                $review['rating'] = (int)$review['rating'];
            }
            unset($review);
            $breakdownQuery = $this->db->prepare('SELECT rating AS stars, COUNT(*) AS count FROM product_reviews WHERE product_id = ? GROUP BY rating ORDER BY rating DESC');
            $breakdownQuery->execute([$row['id']]);
            $breakdown = array_fill(1, 5, 0);
            foreach ($breakdownQuery->fetchAll() as $distribution) {
                $breakdown[(int)$distribution['stars']] = (int)$distribution['count'];
            }
            $row['ratingBreakdown'] = [];
            for ($stars = 5; $stars >= 1; $stars--) {
                $row['ratingBreakdown'][] = ['stars' => $stars, 'count' => $breakdown[$stars]];
            }
        } else {
            unset($row['variations']);
        }
        $row['id'] = (int)$row['id'];
        $row['price'] = (float)$row['price'];
        $row['salePrice'] = $row['sale_price'] !== null ? (float)$row['sale_price'] : null;
        $row['size_guide'] = $row['size_guide_url'] ?? null;
        $row['thakur_type'] = $row['thakur_type'] ?? null;
        $row['rating'] = $row['review_average'] !== null ? round((float)$row['review_average'], 1) : null;
        $row['reviewCount'] = (int)$row['review_count'];
        $row['title'] = $row['name'];
        $row['excerpt'] = (string)($row['short_description'] ?? '');
        $row['description'] = nl2br(htmlspecialchars((string)($row['description'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
        $row['image'] = (string)($row['image_url'] ?? '/images/brand.webp');
        $row['gallery'] = $imageQuery->fetchAll();
        $row['categories'] = $categoryQuery->fetchAll();
        $row['isBestseller'] = (bool)$row['is_bestseller'];
        $row['isNewArrival'] = (bool)$row['is_new_arrival'];
        $row['isCombo'] = (bool)$row['is_combo'];
        unset($row['image_url'], $row['short_description'], $row['is_bestseller'], $row['is_new_arrival'], $row['is_combo'], $row['status'], $row['review_average'], $row['review_count']);
        return $row;
    }

    private function productSelect(): string
    {
        return 'SELECT p.*, review_summary.average_rating AS review_average, COALESCE(review_summary.review_count, 0) AS review_count
            FROM products p
            LEFT JOIN (
                SELECT product_id, AVG(rating) AS average_rating, COUNT(*) AS review_count
                FROM product_reviews
                GROUP BY product_id
            ) review_summary ON review_summary.product_id = p.id';
    }
}
