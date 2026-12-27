<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use PDO;

final class ProductReviewAdminController
{
    public static function view(): string
    {
        AdminPanelController::requireAdmin(['master_admin', 'content_admin']);
        $db = Database::connection();
        $products = $db->query('SELECT id, name FROM products ORDER BY name, id')->fetchAll();
        $editId = filter_var($_GET['edit'] ?? null, FILTER_VALIDATE_INT);
        $review = null;
        if ($editId) {
            $query = $db->prepare('SELECT * FROM product_reviews WHERE id = ?');
            $query->execute([$editId]);
            $review = $query->fetch();
            if (!$review) self::fail('Product review not found.');
        }
        $review ??= [
            'id' => '',
            'product_id' => (int)($products[0]['id'] ?? 0),
            'reviewer_name' => '',
            'title' => '',
            'body' => '',
            'rating' => 5,
            'review_date' => date('Y-m-d'),
        ];
        $productOptions = '<option value="">Select a product</option>';
        foreach ($products as $product) {
            $productId = (int)$product['id'];
            $productOptions .= '<option value="' . $productId . '"' . ((int)$review['product_id'] === $productId ? ' selected' : '') . '>' . AdminPanelController::e($product['name']) . '</option>';
        }
        $ratingOptions = '';
        for ($stars = 5; $stars >= 1; $stars--) {
            $ratingOptions .= '<option value="' . $stars . '"' . ((int)$review['rating'] === $stars ? ' selected' : '') . '>' . $stars . ' star' . ($stars === 1 ? '' : 's') . '</option>';
        }
        $form = '<section class="panel"><h2>' . ($review['id'] ? 'Edit product review' : 'Add product review') . '</h2><p class="muted">Reviews are created and maintained by admins. Customers cannot submit reviews.</p>'
            . '<form method="post" action="' . Response::url('/admin/product-reviews/save') . '"><input type="hidden" name="_csrf" value="' . AdminPanelController::csrf() . '"><input type="hidden" name="id" value="' . AdminPanelController::e((string)$review['id']) . '"><div class="form-grid">'
            . AdminPanelController::select('Product', 'productId', $productOptions)
            . AdminPanelController::input('Reviewer name', 'reviewerName', $review['reviewer_name'], true, 'text', 'maxlength="160"')
            . AdminPanelController::select('Star rating', 'rating', $ratingOptions)
            . AdminPanelController::input('Review date', 'reviewDate', $review['review_date'], true, 'date')
            . AdminPanelController::input('Review title', 'title', $review['title'], true, 'text', 'maxlength="200"')
            . AdminPanelController::textarea('Review description', 'body', $review['body'], 6)
            . '</div><button class="button" type="submit">' . ($review['id'] ? 'Save review' : 'Add review') . '</button>'
            . ($review['id'] ? ' <a class="button secondary" href="' . Response::url('/admin?view=reviews') . '">Cancel</a>' : '')
            . '</form></section>';

        $totalReviews = (int)$db->query('SELECT COUNT(*) FROM product_reviews')->fetchColumn();
        $perPage = 50;
        $pageInput = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT);
        $page = $pageInput === false ? 1 : max(1, min(100000, $pageInput));
        $pageCount = max(1, (int)ceil($totalReviews / $perPage));
        $page = min($page, $pageCount);
        $rowsQuery = $db->prepare('SELECT r.id, r.reviewer_name, r.title, r.body, r.rating, r.review_date, p.name AS product_name FROM product_reviews r JOIN products p ON p.id = r.product_id ORDER BY r.review_date DESC, r.id DESC LIMIT ? OFFSET ?');
        $rowsQuery->bindValue(1, $perPage, PDO::PARAM_INT);
        $rowsQuery->bindValue(2, ($page - 1) * $perPage, PDO::PARAM_INT);
        $rowsQuery->execute();
        $rows = $rowsQuery->fetchAll();
        $tableRows = '';
        foreach ($rows as $row) {
            $rating = (int)$row['rating'];
            $excerpt = mb_substr((string)$row['body'], 0, 180);
            if (mb_strlen((string)$row['body']) > 180) $excerpt .= '…';
            $tableRows .= '<tr><td>' . AdminPanelController::e($row['product_name']) . '<small>' . AdminPanelController::e($row['reviewer_name']) . '</small></td>'
                . '<td><strong>' . AdminPanelController::e($row['title']) . '</strong><small>' . AdminPanelController::e($excerpt) . '</small></td>'
                . '<td><span class="review-stars" aria-label="' . $rating . ' out of 5 stars">' . str_repeat('★', $rating) . str_repeat('☆', 5 - $rating) . '</span></td>'
                . '<td>' . AdminPanelController::e((string)$row['review_date']) . '</td>'
                . '<td><a href="' . Response::url('/admin?view=reviews&edit=' . (int)$row['id']) . '">Edit</a> · '
                . AdminPanelController::deleteForm('/admin/product-reviews/delete', (int)$row['id'], 'Delete this product review?') . '</td></tr>';
        }
        $pagination = '<div class="quick-actions"><span class="muted">Showing ' . ($totalReviews ? (($page - 1) * $perPage + 1) . '–' . min($page * $perPage, $totalReviews) : '0') . ' of ' . $totalReviews . ' reviews</span>';
        if ($page > 1) $pagination .= '<a class="button secondary" href="' . Response::url('/admin?view=reviews&page=' . ($page - 1)) . '">Previous</a>';
        if ($page < $pageCount) $pagination .= '<a class="button secondary" href="' . Response::url('/admin?view=reviews&page=' . ($page + 1)) . '">Next</a>';
        $pagination .= '</div>';
        $list = '<section class="panel"><div class="panel-heading"><div><h2>Product reviews</h2><p class="muted">The storefront average rating and review count are calculated from these records.</p></div><a class="button" href="' . Response::url('/admin?view=reviews&new=1') . '">Add review</a></div>'
            . '<div class="table-wrap"><table><thead><tr><th>Product / reviewer</th><th>Review</th><th>Rating</th><th>Date</th><th></th></tr></thead><tbody>'
            . ($tableRows ?: '<tr><td class="empty" colspan="5">No product reviews yet.</td></tr>')
            . '</tbody></table></div>' . $pagination . '</section><style>.review-stars{color:#ed701d;white-space:nowrap}</style>';
        if (!$products) {
            $form = '<section class="panel"><h2>Product reviews</h2><p class="empty">Add a product before creating a review.</p></section>';
        } elseif (!isset($_GET['new']) && !$review['id']) {
            $form = '';
        }
        return $form . $list;
    }

    public static function save(Request $request): never
    {
        $admin = AdminPanelController::requireAdmin(['master_admin', 'content_admin']);
        AdminPanelController::verifyCsrf($request);
        $rawId = self::submittedText($request, 'id');
        $id = $rawId === '' ? null : filter_var($rawId, FILTER_VALIDATE_INT);
        $productId = filter_var($request->body['productId'] ?? null, FILTER_VALIDATE_INT);
        $reviewerName = self::submittedText($request, 'reviewerName');
        $title = self::submittedText($request, 'title');
        $body = self::submittedText($request, 'body');
        $rating = filter_var($request->body['rating'] ?? null, FILTER_VALIDATE_INT);
        $reviewDate = self::submittedText($request, 'reviewDate');
        if (($rawId !== '' && ($id === false || $id < 1))
            || $productId === false || $productId < 1
            || $reviewerName === '' || mb_strlen($reviewerName) > 160
            || $title === '' || mb_strlen($title) > 200
            || $body === '' || mb_strlen($body) > 10000
            || $rating === false || $rating < 1 || $rating > 5
            || !self::validDate($reviewDate)) {
            self::fail('Check the product, reviewer name, title, description, 1–5 star rating, and review date.');
        }
        $db = Database::connection();
        $product = $db->prepare('SELECT id FROM products WHERE id = ?');
        $product->execute([$productId]);
        if (!$product->fetchColumn()) self::fail('The selected product no longer exists.');

        if ($id === null) {
            $query = $db->prepare('INSERT INTO product_reviews (product_id, reviewer_name, title, body, rating, review_date) VALUES (?, ?, ?, ?, ?, ?)');
            $query->execute([$productId, $reviewerName, $title, $body, $rating, $reviewDate]);
            $id = (int)$db->lastInsertId();
            $action = 'product_review.created';
        } else {
            $query = $db->prepare('UPDATE product_reviews SET product_id = ?, reviewer_name = ?, title = ?, body = ?, rating = ?, review_date = ? WHERE id = ?');
            $query->execute([$productId, $reviewerName, $title, $body, $rating, $reviewDate, $id]);
            if ($query->rowCount() === 0) {
                $exists = $db->prepare('SELECT 1 FROM product_reviews WHERE id = ?');
                $exists->execute([$id]);
                if (!$exists->fetchColumn()) self::fail('Product review not found.');
            }
            $action = 'product_review.updated';
        }
        AdminPanelController::audit($db, $admin, $action, 'product_reviews', $id);
        AdminPanelController::flash('Product review saved.');
        Response::redirect('/admin?view=reviews');
    }

    public static function delete(Request $request): never
    {
        $admin = AdminPanelController::requireAdmin(['master_admin', 'content_admin']);
        AdminPanelController::verifyCsrf($request);
        $id = filter_var($request->body['id'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) self::fail('Invalid product review.');
        $db = Database::connection();
        $query = $db->prepare('DELETE FROM product_reviews WHERE id = ?');
        $query->execute([$id]);
        if ($query->rowCount() !== 1) self::fail('Product review not found.');
        AdminPanelController::audit($db, $admin, 'product_review.deleted', 'product_reviews', $id);
        AdminPanelController::flash('Product review deleted.');
        Response::redirect('/admin?view=reviews');
    }

    private static function validDate(string $value): bool
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts)) return false;
        $year = (int)$parts[1];
        $month = (int)$parts[2];
        $day = (int)$parts[3];
        return $year >= 1000 && checkdate($month, $day, $year);
    }

    private static function submittedText(Request $request, string $key): string
    {
        $value = $request->body[$key] ?? '';
        if (!is_string($value) && !is_numeric($value)) self::fail('Invalid review form data.');
        return trim((string)$value);
    }

    private static function fail(string $message): never
    {
        AdminPanelController::flash($message, 'error');
        Response::redirect('/admin?view=reviews');
    }
}
